<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class WeeklyReviewService
{
    public function __construct(
        private readonly WorkloadForecastService $forecastService,
        private readonly ReviewQueueService $reviewQueueService,
        private readonly AchievementService $achievementService,
    ) {}

    /**
     * Build a Monday–Sunday weekly academic review for the selected week.
     *
     * @suppress PHP6613
     *
     * @return array<string, mixed>
     */
    public function buildForWeek(User $user, ?string $weekStartStr = null, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $weekStart = $weekStartStr
            ? CarbonImmutable::parse($weekStartStr)->startOfWeek()
            : $now->startOfWeek();
        $weekEnd = $weekStart->endOfWeek();
        $isCurrentWeek = $weekStart->isSameDay($now->startOfWeek());
        $isFutureWeek = $weekStart->isAfter($now->startOfWeek());

        $elapsedDays = $isFutureWeek
            ? 0
            : ($isCurrentWeek ? max(1, $now->dayOfWeekIso) : 7);

        // 1. Tasks due or completed within the selected week
        $tasksDue = $user->tasks()
            ->whereBetween('due_date', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->get(['status']);

        $tasksCompleted = $user->tasks()
            ->where('status', 'Completed')
            ->whereBetween('completed_at', [$weekStart->startOfDay(), $weekEnd->endOfDay()])
            ->get(['completed_at', 'due_date']);

        $withDeadline = $tasksCompleted->filter(fn ($t) => $t->due_date !== null);
        $onTimeCount = $withDeadline->filter(fn ($t) => CarbonImmutable::instance($t->completed_at)->lte(CarbonImmutable::parse($t->due_date->toDateString())->endOfDay()))->count();

        // 2. Study sessions within the selected week
        $sessions = $user->studySessions()
            ->with('subject:id,code,name,color')
            ->whereBetween('session_date', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->get();
        $studyMinutes = (int) $sessions->sum('duration_minutes');
        $activeDays = $sessions->pluck('session_date')->filter()->map(fn ($d) => $d->toDateString())->unique()->count();
        $goalMinutes = $isCurrentWeek
            ? max(0, $user->weekly_study_goal_hours * 60)
            : (int) DB::table('weekly_study_goals')->where('user_id', $user->id)
                ->where('week_start', $weekStart->toDateString())->value('goal_minutes');
        $weekAchievements = $user->achievements()
            ->whereBetween('achieved_at', [$weekStart->startOfDay(), $weekEnd->endOfDay()])
            ->pluck('slug');
        if ($weekAchievements->isEmpty()) {
            $milestones = 0;
        } else {
            $milestones = collect($this->achievementService->catalogForUser($user))->filter(
                fn (array $milestone): bool => $milestone['unlocked'] && $milestone['achieved_at'] !== null
                    && CarbonImmutable::parse($milestone['achieved_at'])->betweenIncluded($weekStart->startOfDay(), $weekEnd->endOfDay())
            )->count();
        }

        $bySubject = $sessions->groupBy('subject_id')->map(function ($rows) {
            $sub = $rows->first()?->subject;

            return [
                'code' => $sub?->code ?? 'GEN',
                'name' => $sub?->name ?? 'General',
                'color' => $sub?->color ?? '#176A58',
                'minutes' => (int) $rows->sum('duration_minutes'),
            ];
        })->sortByDesc('minutes')->values()->all();

        // 3. Planning execution inside the selected week
        $blocks = $user->studyBlocks()
            ->whereBetween('scheduled_start', [$weekStart->startOfDay(), $weekEnd->endOfDay()])
            ->get();
        $plannedMinutes = (int) $blocks->whereIn('status', ['scheduled', 'completed', 'missed'])->sum('planned_minutes');
        $linkedBlockIds = $blocks->pluck('id')->all();
        $linkedMinutes = $linkedBlockIds !== []
            ? (int) $user->studySessions()->whereIn('study_block_id', $linkedBlockIds)->sum('duration_minutes')
            : 0;
        $acceptedRecoveryPlans = $user->recoveryPlans()
            ->where('status', 'accepted')
            ->whereBetween('decided_at', [$weekStart->startOfDay(), $weekEnd->endOfDay()])
            ->count();
        $recoveryBlocks = $blocks->filter(fn ($b) => $b->recovery_plan_id !== null || $b->block_type === 'recovery');

        // 4. Learning activity inside the selected week (scheduled vs free kept separate)
        $reviews = $user->flashcardReviews()
            ->whereBetween('reviewed_at', [$weekStart->startOfDay(), $weekEnd->endOfDay()])
            ->toBase()->selectRaw('is_scheduled, rating, COUNT(*) as total')
            ->groupBy('is_scheduled', 'rating')->get();
        $scheduledReviews = $reviews->where('is_scheduled', true);
        $freeReviews = $reviews->where('is_scheduled', false);

        $ratingCounts = [
            'again' => (int) $scheduledReviews->where('rating', 'again')->sum('total'),
            'hard' => (int) $scheduledReviews->where('rating', 'hard')->sum('total'),
            'good' => (int) $scheduledReviews->where('rating', 'good')->sum('total'),
            'easy' => (int) $scheduledReviews->where('rating', 'easy')->sum('total'),
        ];

        // 5. Private reflection for this exact week
        $reflection = $user->weeklyReflections()
            ->where('week_start_date', $weekStart->toDateString())
            ->first();

        // 6. Next-week outlook (clearly current-state forecast)
        $nextWeekStart = $now->startOfWeek()->addWeek();
        $outlook = $this->forecastService->forecastForPeriod($user, $nextWeekStart, 7, $now);
        $queue = $this->reviewQueueService->build($user, now: $now, includeCards: false);

        return [
            'week_start' => $weekStart->toDateString(),
            'week_end' => $weekEnd->toDateString(),
            'prev_week_start' => $weekStart->subWeek()->toDateString(),
            'next_week_start' => $weekStart->addWeek()->toDateString(),
            'is_current_week' => $isCurrentWeek,
            'is_future_week' => $isFutureWeek,
            'elapsed_days' => $elapsedDays,
            'academic' => [
                'tasks_due_count' => $tasksDue->count(),
                'tasks_completed_count' => $tasksCompleted->count(),
                'completed_with_deadline' => $withDeadline->count(),
                'on_time_count' => $onTimeCount,
                'on_time_rate_percent' => $withDeadline->count() > 0 ? round(($onTimeCount / $withDeadline->count()) * 100, 1) : null,
                'open_due_this_week' => $tasksDue->where('status', '!=', 'Completed')->count(),
            ],
            'study' => [
                'total_minutes' => $studyMinutes,
                'weekly_goal_minutes' => $goalMinutes,
                'goal_attainment_percent' => $goalMinutes > 0 ? round(($studyMinutes / $goalMinutes) * 100, 1) : null,
                'active_days' => $activeDays,
                'consistency_percent' => $elapsedDays > 0 ? round(($activeDays / $elapsedDays) * 100, 1) : null,
                'by_subject' => $bySubject,
            ],
            'planning' => [
                'total_blocks' => $blocks->count(),
                'completed_blocks' => $blocks->where('status', 'completed')->count(),
                'missed_blocks' => $blocks->where('status', 'missed')->count(),
                'rescheduled_blocks' => $blocks->where('status', 'rescheduled')->count(),
                'cancelled_blocks' => $blocks->where('status', 'cancelled')->count(),
                'planned_minutes' => $plannedMinutes,
                'actual_linked_minutes' => $linkedMinutes,
            ],
            'recovery' => [
                'plans_accepted' => $acceptedRecoveryPlans,
                'total_blocks' => $recoveryBlocks->count(),
                'completed_blocks' => $recoveryBlocks->where('status', 'completed')->count(),
                'pending_blocks' => $recoveryBlocks->where('status', 'scheduled')->count(),
                'missed_again_blocks' => $recoveryBlocks->where('status', 'missed')->count(),
            ],
            'learning' => [
                'scheduled_reviews_count' => (int) $scheduledReviews->sum('total'),
                'free_practice_count' => (int) $freeReviews->sum('total'),
                'rating_breakdown' => $ratingCounts,
            ],
            'outlook' => [
                'is_current_snapshot' => true,
                'period_start' => $outlook['period_start'],
                'period_end' => $outlook['period_end'],
                'classification' => $outlook['classification'],
                'usable_capacity_minutes' => $outlook['usable_capacity_minutes'],
                'estimated_workload_minutes' => $outlook['estimated_workload_minutes'],
                'utilization_percent' => $outlook['utilization_percent'],
                'shortfalls_count' => count($outlook['deadline_shortfalls']),
                'current_due_flashcards' => $queue['counts']['included_today'],
            ],
            'milestones_unlocked' => $milestones,
            'reflection' => $reflection ? [
                'went_well' => $reflection->went_well ?? '',
                'challenges' => $reflection->challenges ?? '',
                'improvements' => $reflection->improvements ?? '',
                'next_week_priorities' => $reflection->next_week_priorities ?? '',
                'updated_at' => $reflection->updated_at?->toIso8601String(),
            ] : [
                'went_well' => '',
                'challenges' => '',
                'improvements' => '',
                'next_week_priorities' => '',
                'updated_at' => null,
            ],
        ];
    }
}
