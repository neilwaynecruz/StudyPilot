<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use App\Services\SubjectHealthService;
use App\Services\TaskRiskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SubjectController extends Controller
{
    public function index(Request $request, SubjectHealthService $healthService): JsonResponse
    {
        $query = $request->user()
            ->subjects()
            ->with(['tasks', 'reviewers', 'studySessions']);

        if ($request->boolean('archived')) {
            $query->archived();
        } elseif (! $request->boolean('include_archived')) {
            $query->active();
        }

        $subjects = $query
            ->orderBy('name')
            ->get()
            ->map(fn (Subject $subject) => $this->formatSubject($subject, $healthService))
            ->values();

        return response()->json(['data' => $subjects]);
    }

    public function store(Request $request, SubjectHealthService $healthService): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:32'],
            'instructor' => ['nullable', 'string', 'max:120'],
            'schedule' => ['nullable', 'string', 'max:120'],
            'difficulty_level' => ['required', Rule::in(['Easy', 'Moderate', 'Hard'])],
            'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'semester' => ['required', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $subject = $request->user()->subjects()->create($validated);
        $subject->load(['tasks', 'reviewers', 'studySessions']);

        return response()->json([
            'message' => 'Subject created successfully.',
            'data' => $this->formatSubject($subject, $healthService),
        ], 201);
    }

    public function show(
        Request $request,
        Subject $subject,
        SubjectHealthService $healthService,
        TaskRiskService $taskRiskService
    ): JsonResponse {
        abort_if($subject->user_id !== $request->user()->id, 404);

        $subject->load([
            'tasks' => fn ($q) => $q->with('subtasks')->orderBy('due_date'),
            'reviewers' => fn ($q) => $q->latest(),
            'studySessions' => fn ($q) => $q->with(['task:id,title', 'reviewer:id,title'])->orderByDesc('session_date')->orderByDesc('id'),
        ]);

        $payload = $this->formatSubject($subject, $healthService);
        $payload['tasks'] = $subject->tasks->map(function ($task) use ($taskRiskService): array {
            $risk = $taskRiskService->evaluate($task);

            return [
                'id' => $task->id,
                'title' => $task->title,
                'task_type' => $task->task_type,
                'priority' => $task->priority,
                'difficulty' => $task->difficulty,
                'due_date' => $task->due_date?->toDateString(),
                'estimated_hours' => (float) $task->estimated_hours,
                'progress' => (int) $task->progress,
                'status' => $risk['risk_label'] === 'Overdue' ? 'Overdue' : $task->status,
                'risk_label' => $risk['risk_label'],
                'risk_score' => $risk['risk_score'],
                'risk_reason' => $risk['risk_reason'],
                'days_until_due' => $risk['days_until_due'],
                'subtasks_count' => $task->subtasks->count(),
                'subtasks_done' => $task->subtasks->where('is_completed', true)->count(),
            ];
        })->values();

        $payload['reviewers'] = $subject->reviewers->map(fn ($r) => [
            'id' => $r->id,
            'title' => $r->title,
            'topic' => $r->topic,
            'tags' => $r->tags ?? [],
            'confidence_level' => $r->confidence_level,
            'confidence_label' => $r->confidenceLabel(),
            'is_weak' => $r->isWeak(),
            'last_reviewed_at' => $r->last_reviewed_at?->toIso8601String(),
        ])->values();

        $payload['study_sessions'] = $subject->studySessions->take(15)->map(fn ($s) => [
            'id' => $s->id,
            'duration_minutes' => (int) $s->duration_minutes,
            'session_date' => $s->session_date?->toDateString(),
            'notes' => $s->notes,
            'focus_rating' => $s->focus_rating,
            'task' => $s->task ? ['id' => $s->task->id, 'title' => $s->task->title] : null,
            'reviewer' => $s->reviewer ? ['id' => $s->reviewer->id, 'title' => $s->reviewer->title] : null,
        ])->values();

        return response()->json(['data' => $payload]);
    }

    public function update(Request $request, Subject $subject, SubjectHealthService $healthService): JsonResponse
    {
        abort_if($subject->user_id !== $request->user()->id, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:32'],
            'instructor' => ['nullable', 'string', 'max:120'],
            'schedule' => ['nullable', 'string', 'max:120'],
            'difficulty_level' => ['required', Rule::in(['Easy', 'Moderate', 'Hard'])],
            'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'semester' => ['required', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $subject->update($validated);
        $subject->load(['tasks', 'reviewers', 'studySessions']);

        return response()->json([
            'message' => 'Subject updated successfully.',
            'data' => $this->formatSubject($subject, $healthService),
        ]);
    }

    public function archive(Request $request, Subject $subject, SubjectHealthService $healthService): JsonResponse
    {
        abort_if($subject->user_id !== $request->user()->id, 404);

        $cancelledBlocks = DB::transaction(function () use ($subject): int {
            $subject->update(['archived_at' => now()]);

            // Safely deactivate future scheduled study blocks while preserving completed/historical records
            return $subject->studyBlocks()
                ->where('status', 'scheduled')
                ->where('scheduled_start', '>=', now())
                ->update(['status' => 'cancelled']);
        });

        $subject->load(['tasks', 'reviewers', 'studySessions']);

        return response()->json([
            'message' => "Archived {$subject->name}. Historical tasks, reviewers, and sessions are preserved.",
            'cancelled_future_blocks' => $cancelledBlocks,
            'data' => $this->formatSubject($subject, $healthService),
        ]);
    }

    public function restore(Request $request, Subject $subject, SubjectHealthService $healthService): JsonResponse
    {
        abort_if($subject->user_id !== $request->user()->id, 404);
        $subject->update(['archived_at' => null]);
        $subject->load(['tasks', 'reviewers', 'studySessions']);

        return response()->json([
            'message' => "Restored {$subject->name} to your active subjects.",
            'data' => $this->formatSubject($subject, $healthService),
        ]);
    }

    public function destroy(Request $request, Subject $subject): JsonResponse
    {
        abort_if($subject->user_id !== $request->user()->id, 404);

        $subject->delete();

        return response()->json(['message' => 'Subject deleted successfully.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSubject(Subject $subject, SubjectHealthService $healthService): array
    {
        return [
            'id' => $subject->id,
            'name' => $subject->name,
            'code' => $subject->code,
            'instructor' => $subject->instructor,
            'schedule' => $subject->schedule,
            'difficulty_level' => $subject->difficulty_level,
            'color' => $subject->color,
            'semester' => $subject->semester,
            'description' => $subject->description,
            'archived_at' => $subject->archived_at?->toIso8601String(),
            'is_archived' => $subject->isArchived(),
            'future_blocks_count' => $subject->studyBlocks()->where('status', 'scheduled')->where('scheduled_start', '>=', now())->count(),
            'health' => $healthService->evaluate($subject),
            'created_at' => $subject->created_at?->toIso8601String(),
        ];
    }
}
