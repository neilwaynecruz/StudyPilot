<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StudySession;
use App\Services\AchievementService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StudySessionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $subjectFilter = $request->filled('subject_id') ? (int) $request->query('subject_id') : null;

        // Single study_sessions query serves both the list and the per-subject weekly balance
        $allUserSessions = $user->studySessions()
            ->with(['subject', 'task:id,title', 'reviewer:id,title,topic'])
            ->orderByDesc('session_date')
            ->orderByDesc('id')
            ->get();

        $filteredSessions = $subjectFilter !== null
            ? $allUserSessions->where('subject_id', $subjectFilter)
            : $allUserSessions;

        $totalSessions = $filteredSessions->count();
        $visibleSessions = $request->filled('limit')
            ? $filteredSessions->take(max(10, min(200, (int) $request->query('limit'))))
            : $filteredSessions;

        $sessions = $visibleSessions->map(fn (StudySession $s) => $this->formatSession($s))->values();

        // Study Time Balance calculation
        $today = CarbonImmutable::today();
        $weekStart = $today->startOfWeek()->toDateString();
        $daysElapsed = max(1, $today->dayOfWeekIso);

        $subjects = $user->subjects()
            ->with(['tasks:id,subject_id,title,due_date,status'])
            ->get();

        $sessionsBySubject = $allUserSessions->groupBy('subject_id');
        $activeSubjectIds = $subjects->pluck('id')->flip();
        $subjectScopedSessions = $allUserSessions->filter(
            fn (StudySession $s): bool => $s->subject_id !== null && $activeSubjectIds->has($s->subject_id)
        );
        $weekSessions = $subjectScopedSessions->filter(
            fn ($s) => $s->session_date && $s->session_date->toDateString() >= $weekStart
        );

        $weekMinutes = (int) $weekSessions->sum('duration_minutes');
        $totalMinutes = (int) $subjectScopedSessions->sum('duration_minutes');

        $perSubject = $subjects->map(function ($subject) use ($sessionsBySubject, $weekStart, $today): array {
            $subjectSessions = $sessionsBySubject->get($subject->id, collect());
            $subWeekMins = (int) $subjectSessions
                ->filter(fn ($s) => $s->session_date && $s->session_date->toDateString() >= $weekStart)
                ->sum('duration_minutes');
            $subTotalMins = (int) $subjectSessions->sum('duration_minutes');

            $upcomingTask = $subject->tasks
                ->where('status', '!=', 'Completed')
                ->filter(fn ($t) => $t->due_date && $t->due_date->toDateString() >= $today->toDateString())
                ->sortBy('due_date')
                ->first();

            return [
                'id' => $subject->id,
                'name' => $subject->name,
                'code' => $subject->code,
                'color' => $subject->color,
                'minutes_this_week' => $subWeekMins,
                'hours_this_week' => round($subWeekMins / 60, 1),
                'total_hours' => round($subTotalMins / 60, 1),
                'has_upcoming_task' => $upcomingTask !== null,
                'upcoming_task_title' => $upcomingTask?->title,
                'upcoming_task_due' => $upcomingTask?->due_date?->toDateString(),
            ];
        })->values();

        $mostStudied = $perSubject->sortByDesc('minutes_this_week')->first();
        $neglectedSubjects = $perSubject->where('minutes_this_week', 0)->values();

        $insights = [];
        foreach ($neglectedSubjects as $ns) {
            if ($ns['has_upcoming_task']) {
                $insights[] = "{$ns['name']} has no study session this week, but it has an upcoming task ({$ns['upcoming_task_title']}). Consider reviewing it today.";
            }
        }
        if (count($insights) === 0 && $neglectedSubjects->isNotEmpty()) {
            $names = $neglectedSubjects->pluck('code')->take(3)->implode(', ');
            $insights[] = "No study sessions logged this week for: {$names}.";
        }

        return response()->json([
            'data' => $sessions,
            'meta' => [
                'total' => $totalSessions,
                'loaded' => $sessions->count(),
                'has_more' => $sessions->count() < $totalSessions,
            ],
            'balance' => [
                'total_hours' => round($totalMinutes / 60, 1),
                'weekly_hours' => round($weekMinutes / 60, 1),
                'weekly_minutes' => $weekMinutes,
                'weekly_goal_hours' => (int) $user->weekly_study_goal_hours,
                'avg_daily_minutes' => (int) round($weekMinutes / $daysElapsed),
                'most_studied' => ($mostStudied && $mostStudied['minutes_this_week'] > 0) ? $mostStudied : null,
                'neglected_subjects' => $neglectedSubjects,
                'per_subject' => $perSubject,
                'insights' => $insights,
            ],
        ]);
    }

    public function store(Request $request, AchievementService $achievementService): JsonResponse
    {
        $validated = $this->validateSession($request);
        $focusKey = $request->validate(['focus_session_id' => ['nullable', 'uuid']])['focus_session_id'] ?? null;

        $session = DB::transaction(function () use ($request, $validated, $focusKey): StudySession {
            $sessions = $request->user()->studySessions();
            $session = $focusKey === null
                ? $sessions->create($validated)
                : $sessions->createOrFirst(['focus_session_id' => $focusKey], $validated);

            if (! $session->wasRecentlyCreated) {
                return $session;
            }

            if (! empty($validated['reviewer_id'])) {
                $request->user()->reviewers()->whereKey($validated['reviewer_id'])->update([
                    'last_reviewed_at' => now(),
                ]);
            }

            if (! empty($validated['study_block_id'])) {
                // Completing a study block does NOT automatically mark the academic task completed
                $request->user()->studyBlocks()
                    ->whereKey($validated['study_block_id'])
                    ->where('status', 'scheduled')
                    ->update([
                        'status' => 'completed',
                        'completed_at' => now(),
                    ]);
            }

            return $session;
        });

        $achievementService->recordWeeklyGoal($request->user());
        $session->load(['subject', 'task:id,title', 'reviewer:id,title,topic']);

        return response()->json([
            'message' => 'Study session saved.',
            'data' => $this->formatSession($session),
        ], $session->wasRecentlyCreated ? 201 : 200);
    }

    public function update(Request $request, StudySession $studySession, AchievementService $achievementService): JsonResponse
    {
        abort_if($studySession->user_id !== $request->user()->id, 404);

        $validated = $this->validateSession($request);

        $studySession->update($validated);
        $achievementService->recordWeeklyGoal($request->user());
        $studySession->load(['subject', 'task:id,title', 'reviewer:id,title,topic']);

        return response()->json([
            'message' => 'Study session updated.',
            'data' => $this->formatSession($studySession),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSession(Request $request): array
    {
        $userId = $request->user()->id;
        $subjectId = (int) $request->input('subject_id');

        return $request->validate([
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->where('user_id', $userId)],
            'task_id' => [
                'nullable',
                'integer',
                Rule::exists('tasks', 'id')->where(fn ($q) => $q->where('user_id', $userId)->where('subject_id', $subjectId)),
            ],
            'reviewer_id' => [
                'nullable',
                'integer',
                Rule::exists('reviewers', 'id')->where(fn ($q) => $q->where('user_id', $userId)->where('subject_id', $subjectId)),
            ],
            'study_block_id' => [
                'nullable',
                'integer',
                Rule::exists('study_blocks', 'id')->where(fn ($q) => $q->where('user_id', $userId)->where('subject_id', $subjectId)),
            ],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:720'],
            'session_date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'focus_rating' => ['nullable', 'integer', 'min:1', 'max:5'],
        ]);
    }

    public function destroy(Request $request, StudySession $studySession): JsonResponse
    {
        abort_if($studySession->user_id !== $request->user()->id, 404);

        $studySession->delete();

        return response()->json(['message' => 'Study session deleted.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSession(StudySession $s): array
    {
        return [
            'id' => $s->id,
            'subject_id' => $s->subject_id,
            'task_id' => $s->task_id,
            'reviewer_id' => $s->reviewer_id,
            'study_block_id' => $s->study_block_id,
            'duration_minutes' => (int) $s->duration_minutes,
            'session_date' => $s->session_date?->toDateString(),
            'notes' => $s->notes,
            'focus_rating' => $s->focus_rating,
            'subject' => $s->subject ? [
                'id' => $s->subject->id,
                'name' => $s->subject->name,
                'code' => $s->subject->code,
                'color' => $s->subject->color,
            ] : null,
            'task' => $s->task ? ['id' => $s->task->id, 'title' => $s->task->title] : null,
            'reviewer' => $s->reviewer ? ['id' => $s->reviewer->id, 'title' => $s->reviewer->title, 'topic' => $s->reviewer->topic] : null,
            'created_at' => $s->created_at?->toIso8601String(),
        ];
    }
}
