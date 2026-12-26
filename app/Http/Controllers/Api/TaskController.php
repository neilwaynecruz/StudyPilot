<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\Task;
use App\Services\MissedBlockDetectionService;
use App\Services\RemainingWorkloadService;
use App\Services\StudyLoadService;
use App\Services\TaskRiskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    public function index(Request $request, TaskRiskService $riskService, StudyLoadService $studyLoadService): JsonResponse
    {
        $query = $request->user()
            ->tasks()
            ->with(['subject', 'subtasks']);

        if (! $request->boolean('include_archived')) {
            $query->whereHas('subject', fn ($q) => $q->whereNull('archived_at'));
        }

        if ($request->filled('subject_id')) {
            $query->where('subject_id', (int) $request->query('subject_id'));
        }

        if ($request->filled('priority')) {
            $query->where('priority', $request->query('priority'));
        }

        if ($request->filled('status')) {
            $status = (string) $request->query('status');
            if ($status === 'Overdue') {
                $query->where('status', '!=', 'Completed')->whereDate('due_date', '<', now()->toDateString());
            } else {
                $query->where('status', $status);
            }
        }

        if ($request->filled('due_filter')) {
            $today = now()->toDateString();
            match ($request->query('due_filter')) {
                'today' => $query->whereDate('due_date', $today),
                'week' => $query->whereBetween('due_date', [$today, now()->addDays(7)->toDateString()]),
                'overdue' => $query->where('status', '!=', 'Completed')->whereDate('due_date', '<', $today),
                default => null,
            };
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->query('search'));
            $query->where(function ($q) use ($term): void {
                $q->where('title', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%")
                    ->orWhere('task_type', 'like', "%{$term}%");
            });
        }

        $tasks = $query->get()->map(fn (Task $task) => $this->formatTask($task, $riskService, $studyLoadService));

        $sortBy = (string) $request->query('sort', 'deadline');
        $priorityWeight = ['High' => 3, 'Medium' => 2, 'Low' => 1];

        $sorted = match ($sortBy) {
            'priority' => $tasks->sort(fn (array $a, array $b) => (($priorityWeight[$b['priority']] ?? 0) <=> ($priorityWeight[$a['priority']] ?? 0))
                ?: strcmp($a['due_date'] ?? '9999-99-99', $b['due_date'] ?? '9999-99-99')
                ?: ($a['id'] <=> $b['id'])),
            'risk' => $tasks->sort(fn (array $a, array $b) => ($b['risk_score'] <=> $a['risk_score'])
                ?: strcmp($a['due_date'] ?? '9999-99-99', $b['due_date'] ?? '9999-99-99')
                ?: ($a['id'] <=> $b['id'])),
            'load' => $tasks->sort(fn (array $a, array $b) => ($b['priority_score'] <=> $a['priority_score'])
                ?: strcmp($a['due_date'] ?? '9999-99-99', $b['due_date'] ?? '9999-99-99')
                ?: ($a['id'] <=> $b['id'])),
            default => $tasks->sort(fn (array $a, array $b) => strcmp(
                $a['status'] === 'Completed' ? '9999-99-99' : ($a['due_date'] ?? '9999-99-98'),
                $b['status'] === 'Completed' ? '9999-99-99' : ($b['due_date'] ?? '9999-99-98'),
            ) ?: ($a['id'] <=> $b['id'])),
        };

        $sortedValues = $sorted->values();
        $total = $sortedValues->count();
        $items = $request->filled('limit')
            ? $sortedValues->take(max(10, min(200, (int) $request->query('limit'))))->values()
            : $sortedValues;

        return response()->json([
            'data' => $items,
            'meta' => [
                'total' => $total,
                'loaded' => $items->count(),
                'has_more' => $items->count() < $total,
            ],
        ]);
    }

    public function store(
        Request $request,
        TaskRiskService $riskService,
        StudyLoadService $studyLoadService
    ): JsonResponse {
        $validated = $this->validateTask($request);

        $task = DB::transaction(function () use ($request, $validated): Task {
            $progress = (int) ($validated['progress'] ?? 0);
            $status = $validated['status'] ?? ($progress >= 100 ? 'Completed' : ($progress > 0 ? 'In Progress' : 'Pending'));
            if ($status === 'Completed') {
                $progress = 100;
            }

            $task = $request->user()->tasks()->create([
                'subject_id' => $validated['subject_id'],
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'task_type' => $validated['task_type'],
                'priority' => $validated['priority'],
                'difficulty' => $validated['difficulty'],
                'due_date' => $validated['due_date'],
                'estimated_hours' => $validated['estimated_hours'] ?? 1.0,
                'progress' => $progress,
                'status' => $status,
                'notes' => $validated['notes'] ?? null,
                'completed_at' => $status === 'Completed' ? now() : null,
            ]);

            if (! empty($validated['subtasks'])) {
                foreach ($validated['subtasks'] as $subtaskTitle) {
                    $clean = is_array($subtaskTitle) ? trim((string) ($subtaskTitle['title'] ?? '')) : trim((string) $subtaskTitle);
                    if ($clean !== '') {
                        $task->subtasks()->create([
                            'title' => $clean,
                            'is_completed' => is_array($subtaskTitle) ? (bool) ($subtaskTitle['is_completed'] ?? false) : false,
                        ]);
                    }
                }
            }

            return $task;
        });

        $task->load(['subject', 'subtasks']);

        return response()->json([
            'message' => 'Task created successfully.',
            'data' => $this->formatTask($task, $riskService, $studyLoadService),
        ], 201);
    }

    public function show(
        Request $request,
        Task $task,
        TaskRiskService $riskService,
        StudyLoadService $studyLoadService,
        RemainingWorkloadService $remainingWorkloadService,
        MissedBlockDetectionService $missedDetectionService
    ): JsonResponse {
        abort_if($task->user_id !== $request->user()->id, 404);

        $task->load([
            'subject',
            'subtasks',
            'studySessions' => fn ($q) => $q->orderByDesc('session_date')->orderByDesc('id'),
        ]);

        $payload = $this->formatTask($task, $riskService, $studyLoadService);
        $payload['study_sessions'] = $task->studySessions->map(fn ($s) => [
            'id' => $s->id,
            'duration_minutes' => (int) $s->duration_minutes,
            'session_date' => $s->session_date?->toDateString(),
            'notes' => $s->notes,
            'focus_rating' => $s->focus_rating,
        ])->values();

        $remaining = $remainingWorkloadService->evaluateTask($task);
        $payload['remaining_workload'] = [
            'remaining_minutes' => $remaining['remaining_minutes'],
            'logged_minutes' => $remaining['logged_session_minutes'],
            'has_estimate' => ! $remaining['missing_estimate'],
            'effective_progress_percent' => $remaining['effective_progress_percent'],
        ];

        $detected = $missedDetectionService->detectForUser($request->user());
        $payload['missed_blocks'] = array_values(array_filter(
            array_merge($detected['actionable_missed'], $detected['partially_completed']),
            fn (array $b): bool => (int) ($b['task_id'] ?? 0) === $task->id
        ));

        return response()->json(['data' => $payload]);
    }

    public function update(
        Request $request,
        Task $task,
        TaskRiskService $riskService,
        StudyLoadService $studyLoadService
    ): JsonResponse {
        abort_if($task->user_id !== $request->user()->id, 404);

        $validated = $this->validateTask($request);

        $progress = (int) ($validated['progress'] ?? $task->progress);
        $status = $validated['status'] ?? $task->status;

        if ($status === 'Completed') {
            $progress = 100;
            $completedAt = $task->completed_at ?? now();
        } else {
            if ($progress >= 100) {
                $status = 'Completed';
                $completedAt = $task->completed_at ?? now();
            } else {
                $completedAt = null;
                if ($progress > 0 && $status === 'Pending') {
                    $status = 'In Progress';
                }
            }
        }

        $task->update([
            'subject_id' => $validated['subject_id'],
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'task_type' => $validated['task_type'],
            'priority' => $validated['priority'],
            'difficulty' => $validated['difficulty'],
            'due_date' => $validated['due_date'],
            'estimated_hours' => $validated['estimated_hours'] ?? $task->estimated_hours,
            'progress' => $progress,
            'status' => $status,
            'notes' => $validated['notes'] ?? null,
            'completed_at' => $completedAt,
        ]);

        $task->load(['subject', 'subtasks']);
        if ($task->status === 'Completed') {
            $this->resolveTaskAlerts($request->user()->id, $task->id);
        }

        return response()->json([
            'message' => 'Task updated successfully.',
            'data' => $this->formatTask($task, $riskService, $studyLoadService),
        ]);
    }

    public function toggleComplete(
        Request $request,
        Task $task,
        TaskRiskService $riskService,
        StudyLoadService $studyLoadService
    ): JsonResponse {
        abort_if($task->user_id !== $request->user()->id, 404);

        if ($task->status === 'Completed') {
            $subtasks = $task->subtasks()->get();
            if ($subtasks->isNotEmpty()) {
                $done = $subtasks->where('is_completed', true)->count();
                $reopenedProgress = min(99, (int) round(($done / $subtasks->count()) * 100));
            } else {
                $reopenedProgress = $task->progress >= 100 ? 75 : $task->progress;
            }

            $task->update([
                'status' => $reopenedProgress > 0 ? 'In Progress' : 'Pending',
                'progress' => $reopenedProgress,
                'completed_at' => null,
            ]);
        } else {
            $task->update([
                'status' => 'Completed',
                'progress' => 100,
                'completed_at' => now(),
            ]);
            $this->resolveTaskAlerts($request->user()->id, $task->id);
        }

        $task->load(['subject', 'subtasks']);

        return response()->json([
            'message' => $task->status === 'Completed' ? 'Task marked as completed.' : 'Task reopened.',
            'data' => $this->formatTask($task, $riskService, $studyLoadService),
        ]);
    }

    public function updateProgress(
        Request $request,
        Task $task,
        TaskRiskService $riskService,
        StudyLoadService $studyLoadService
    ): JsonResponse {
        abort_if($task->user_id !== $request->user()->id, 404);

        $validated = $request->validate([
            'progress' => ['required', 'integer', 'min:0', 'max:100'],
        ]);

        $progress = (int) $validated['progress'];
        $status = $progress >= 100 ? 'Completed' : ($progress > 0 ? 'In Progress' : 'Pending');

        $task->update([
            'progress' => $progress,
            'status' => $status,
            'completed_at' => $status === 'Completed' ? ($task->completed_at ?? now()) : null,
        ]);

        $task->load(['subject', 'subtasks']);
        if ($task->status === 'Completed') {
            $this->resolveTaskAlerts($request->user()->id, $task->id);
        }

        return response()->json([
            'message' => 'Progress updated.',
            'data' => $this->formatTask($task, $riskService, $studyLoadService),
        ]);
    }

    public function destroy(Request $request, Task $task): JsonResponse
    {
        abort_if($task->user_id !== $request->user()->id, 404);

        $task->delete();

        return response()->json(['message' => 'Task deleted successfully.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateTask(Request $request): array
    {
        $userId = $request->user()->id;

        return $request->validate([
            'subject_id' => [
                'required',
                'integer',
                Rule::exists('subjects', 'id')->where('user_id', $userId),
            ],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'task_type' => ['required', Rule::in(Task::TYPES)],
            'priority' => ['required', Rule::in(Task::PRIORITIES)],
            'difficulty' => ['required', Rule::in(Task::DIFFICULTIES)],
            'due_date' => ['required', 'date'],
            'estimated_hours' => ['nullable', 'numeric', 'min:0.25', 'max:100'],
            'progress' => ['nullable', 'integer', 'min:0', 'max:100'],
            // Overdue is always derived from due_date and status, never persisted manually
            'status' => ['nullable', Rule::in(['Pending', 'In Progress', 'Completed'])],
            'notes' => ['nullable', 'string', 'max:3000'],
            'subtasks' => ['nullable', 'array', 'max:30'],
            'subtasks.*' => [function (string $attribute, mixed $value, \Closure $fail): void {
                $title = is_array($value) ? ($value['title'] ?? null) : $value;
                if (! is_string($title) || mb_strlen(trim($title)) > 200) {
                    $fail('Enter a subtask name of up to 200 characters.');
                }
                if (is_array($value) && isset($value['is_completed'])
                    && ! in_array($value['is_completed'], [true, false, 0, 1, '0', '1'], true)) {
                    $fail('Choose whether the subtask is complete.');
                }
            }],
        ], [
            'subject_id.required' => 'Choose a subject for this task.',
            'subject_id.exists' => 'Choose a subject from your workspace.',
            'title.required' => 'Enter a name for this task.',
            'due_date.required' => 'Choose a due date for this task.',
            'due_date.date' => 'Enter a valid due date.',
        ]);
    }

    private function resolveTaskAlerts(int $userId, int $taskId): void
    {
        AppNotification::where('user_id', $userId)
            ->where('is_read', false)
            ->where(function ($q) use ($taskId): void {
                $q->where('dedupe_key', 'like', "due-{$taskId}-%")
                    ->orWhere('dedupe_key', 'like', "critical-{$taskId}-%");
            })
            ->update(['is_read' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatTask(Task $task, TaskRiskService $riskService, StudyLoadService $studyLoadService): array
    {
        $risk = $riskService->evaluate($task);
        $load = $task->status === 'Completed' ? null : $studyLoadService->scoreTask($task);

        return [
            'id' => $task->id,
            'subject_id' => $task->subject_id,
            'subject' => $task->subject ? [
                'id' => $task->subject->id,
                'name' => $task->subject->name,
                'code' => $task->subject->code,
                'color' => $task->subject->color,
                'difficulty_level' => $task->subject->difficulty_level,
            ] : null,
            'title' => $task->title,
            'description' => $task->description,
            'task_type' => $task->task_type,
            'priority' => $task->priority,
            'difficulty' => $task->difficulty,
            'due_date' => $task->due_date?->toDateString(),
            'estimated_hours' => (float) $task->estimated_hours,
            'progress' => (int) $task->progress,
            'status' => $risk['risk_label'] === 'Overdue' ? 'Overdue' : $task->status,
            'raw_status' => $task->status,
            'notes' => $task->notes,
            'completed_at' => $task->completed_at?->toIso8601String(),
            'risk_label' => $risk['risk_label'],
            'risk_score' => $risk['risk_score'],
            'risk_reason' => $risk['risk_reason'],
            'days_until_due' => $risk['days_until_due'],
            'priority_score' => $load['priority_score'] ?? 0,
            'suggested_action' => $load['suggested_action'] ?? null,
            'subtasks' => $task->subtasks->map(fn ($st) => [
                'id' => $st->id,
                'title' => $st->title,
                'is_completed' => (bool) $st->is_completed,
            ])->values(),
            'created_at' => $task->created_at?->toIso8601String(),
        ];
    }
}
