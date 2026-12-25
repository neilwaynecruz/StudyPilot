<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Observable, evidence-based study behavior & planning accuracy analytics.
 * Uses neutral wording, explicit denominators, and minimum sample thresholds.
 */
final class BehaviorAnalyticsService
{
    public const MIN_TASKS_FOR_COMPLETION_PATTERN = 3;

    public const MIN_COMPARABLE_TASKS_FOR_EFFORT = 5;

    public function __construct(
        private readonly LearningAnalyticsService $learningAnalyticsService,
    ) {}

    /**
     * @suppress PHP6613
     *
     * @return array<string, mixed>
     */
    public function buildForUser(User $user, int $days = 30, ?CarbonImmutable $now = null, bool $includeLearning = true): array
    {
        $now ??= CarbonImmutable::now();
        $days = in_array($days, [14, 30, 90], true) ? $days : 30;
        $today = $now->startOfDay();
        $start = $today->subDays($days - 1);
        $elapsedDays = max(1, $days);

        // Study sessions in reporting period
        $sessions = $user->studySessions()
            ->whereBetween('session_date', [$start->toDateString(), $today->toDateString()])
            ->get(['subject_id', 'study_block_id', 'session_date', 'duration_minutes']);

        $activeDates = $sessions->pluck('session_date')
            ->filter()
            ->map(fn ($d) => $d->toDateString())
            ->unique()
            ->values();
        $totalMinutes = (int) $sessions->sum('duration_minutes');
        $activeDaysCount = $activeDates->count();
        $consistencyPct = round(($activeDaysCount / $elapsedDays) * 100, 1);

        // Current week goal attainment (Mon..today)
        $weekStart = $today->startOfWeek();
        $weekMinutes = (int) $sessions
            ->filter(fn ($s) => $s->session_date && $s->session_date->toDateString() >= $weekStart->toDateString())
            ->sum('duration_minutes');
        $weeklyGoalMinutes = max(0, (int) $user->weekly_study_goal_hours * 60);
        $goalAttainmentPct = $weeklyGoalMinutes > 0
            ? round(($weekMinutes / $weeklyGoalMinutes) * 100, 1)
            : null;

        // Study activity heatmap (always uses its own 28-day window regardless of 14/30/90 selector)
        $heatmapSessions = $days >= 28
            ? $sessions
            : $user->studySessions()
                ->whereBetween('session_date', [$today->subDays(27)->toDateString(), $today->toDateString()])
                ->get(['session_date', 'duration_minutes']);
        $minutesByDay = $heatmapSessions->groupBy(fn ($s) => $s->session_date?->toDateString())
            ->map->sum('duration_minutes');
        $heatmap = [];
        for ($d = 27; $d >= 0; $d--) {
            $day = $today->subDays($d);
            $dayStr = $day->toDateString();
            $heatmap[] = [
                'date' => $dayStr,
                'label' => $day->format('M j'),
                'minutes' => (int) $minutesByDay->get($dayStr, 0),
            ];
        }

        // Subject engagement
        $subjects = $user->subjects()
            ->withCount(['tasks as active_tasks_count' => fn ($q) => $q->where('status', '!=', 'Completed')])
            ->get();
        $sessionsBySubject = $sessions->groupBy('subject_id');
        $engagement = $subjects->map(function ($s) use ($sessionsBySubject, $today): array {
            $subSessions = $sessionsBySubject->get($s->id, collect());
            $lastDate = $subSessions->pluck('session_date')->filter()->max();
            $daysSince = $lastDate ? (int) CarbonImmutable::parse($lastDate->toDateString())->diffInDays($today, false) : null;

            return [
                'subject_id' => $s->id,
                'code' => $s->code,
                'name' => $s->name,
                'color' => $s->color,
                'is_archived' => $s->isArchived(),
                'minutes' => (int) $subSessions->sum('duration_minutes'),
                'sessions_count' => $subSessions->count(),
                'days_since_last_study' => $daysSince,
                'active_tasks_count' => $s->active_tasks_count,
            ];
        })->sortByDesc('minutes')->values()->all();

        // Academic completion patterns (completed within period, with valid due_date)
        $completedInPeriod = $user->tasks()
            ->where('status', 'Completed')
            ->whereNotNull('completed_at')
            ->whereBetween('completed_at', [$start->startOfDay(), $now])
            ->get(['completed_at', 'due_date']);

        $withDeadline = $completedInPeriod->filter(fn ($t) => $t->due_date !== null);
        $onTime = 0;
        $late = 0;
        $within24h = 0;

        foreach ($withDeadline as $t) {
            $dueEnd = CarbonImmutable::parse($t->due_date->toDateString())->endOfDay();
            $comp = CarbonImmutable::instance($t->completed_at);
            if ($comp->lte($dueEnd)) {
                $onTime++;
                if ($comp->diffInHours($dueEnd, false) <= 24) {
                    $within24h++;
                }
            } else {
                $late++;
            }
        }

        $deadlineCount = $withDeadline->count();
        $onTimeRate = $deadlineCount > 0 ? round(($onTime / $deadlineCount) * 100, 1) : null;

        // Planned vs Actual (strictly cohort of elapsed non-cancelled blocks + linked study sessions — zero double-counting)
        $elapsedBlocks = $user->studyBlocks()
            ->whereBetween('scheduled_start', [$start->startOfDay(), $now])
            ->get(['id', 'status', 'planned_minutes']);
        $eligibleBlocks = $elapsedBlocks->whereIn('status', ['scheduled', 'completed', 'missed']);
        $completedBlocks = $elapsedBlocks->where('status', 'completed');
        $missedBlocks = $elapsedBlocks->where('status', 'missed');
        $cancelledBlocks = $elapsedBlocks->where('status', 'cancelled');

        $eligibleBlockIds = $eligibleBlocks->pluck('id')->all();
        $unlinkedMinutes = (int) $sessions->whereNull('study_block_id')->sum('duration_minutes');
        $actualLinkedMinutes = $eligibleBlockIds !== []
            ? (int) $user->studySessions()->whereIntegerInRaw('study_block_id', $eligibleBlockIds)->sum('duration_minutes')
            : 0;
        $eligiblePlannedMinutes = (int) $eligibleBlocks->sum('planned_minutes');

        $plannedVsActualRatio = $eligiblePlannedMinutes > 0
            ? round(($actualLinkedMinutes / $eligiblePlannedMinutes) * 100, 1)
            : null;

        $blockEvalDenom = $completedBlocks->count() + $missedBlocks->count();
        $blockCompletionRate = $blockEvalDenom > 0
            ? round(($completedBlocks->count() / $blockEvalDenom) * 100, 1)
            : null;

        // Historical Effort-Estimation Insights (median actual-to-estimated ratio, min 5 comparable completed tasks)
        $effortInsights = $this->computeEffortInsights($user);

        // Descriptive patterns (strictly neutral, evidence-based)
        $patterns = [];
        if ($deadlineCount >= self::MIN_TASKS_FOR_COMPLETION_PATTERN && $within24h >= 2) {
            $patterns[] = "{$within24h} of {$deadlineCount} completed task(s) with deadlines were finished within 24 hours before their due date (completion timing only — not proof of study start time).";
        }
        if ($deadlineCount >= self::MIN_TASKS_FOR_COMPLETION_PATTERN && $late >= 2) {
            $patterns[] = "{$late} of {$deadlineCount} completed task(s) in this period were finished after their deadline.";
        }
        if ($blockEvalDenom >= 3 && $missedBlocks->count() >= 2) {
            $patterns[] = "{$missedBlocks->count()} of {$blockEvalDenom} evaluated study blocks were marked missed.";
        }
        if ($activeDaysCount > 0 && $totalMinutes > 0 && $activeDaysCount <= 3 && $days >= 14) {
            $patterns[] = "Study activity was concentrated on {$activeDaysCount} day(s) during this {$days}-day period.";
        }

        return [
            'period_days' => $days,
            'period_start' => $start->toDateString(),
            'period_end' => $today->toDateString(),
            'consistency' => [
                'active_study_days' => $activeDaysCount,
                'elapsed_days' => $elapsedDays,
                'consistency_percent' => $consistencyPct,
                'total_minutes' => $totalMinutes,
                'avg_minutes_per_active_day' => $activeDaysCount > 0 ? (int) round($totalMinutes / $activeDaysCount) : null,
                'avg_session_minutes' => $sessions->count() > 0 ? (int) round($totalMinutes / $sessions->count()) : null,
                'sessions_count' => $sessions->count(),
                'week_minutes' => $weekMinutes,
                'weekly_goal_minutes' => $weeklyGoalMinutes,
                'weekly_goal_attainment_percent' => $goalAttainmentPct,
                'heatmap_28d' => $heatmap,
            ],
            'completion_patterns' => [
                'completed_total' => $completedInPeriod->count(),
                'with_valid_deadline' => $deadlineCount,
                'on_time_count' => $onTime,
                'late_count' => $late,
                'within_24h_count' => $within24h,
                'on_time_rate_percent' => $onTimeRate,
                'note' => 'Completion timestamps indicate when work was marked done, not when studying began.',
            ],
            'planned_vs_actual' => [
                'eligible_planned_minutes' => $eligiblePlannedMinutes,
                'actual_linked_minutes' => $actualLinkedMinutes,
                'unlinked_minutes' => $unlinkedMinutes,
                'ratio_percent' => $plannedVsActualRatio,
                'completed_blocks' => $completedBlocks->count(),
                'missed_blocks' => $missedBlocks->count(),
                'cancelled_blocks' => $cancelledBlocks->count(),
                'block_completion_rate_percent' => $blockCompletionRate,
                'note' => 'Linked sessions are matched strictly via study_block_id; unlinked sessions are shown separately to prevent double-counting.',
            ],
            'subject_engagement' => $engagement,
            'effort_estimation' => $effortInsights,
            'patterns' => $patterns,
            ...($includeLearning ? ['learning' => $this->learningAnalyticsService->buildForUser($user, $now)] : []),
        ];
    }

    /**
     * Median actual/estimated effort ratio grouped by task_type (min 5 comparable completed tasks).
     *
     * @return array<string, mixed>
     */
    private function computeEffortInsights(User $user): array
    {
        $completed = $user->tasks()
            ->select('task_type', 'estimated_hours')
            ->withSum('studySessions as linked_minutes', 'duration_minutes')
            ->where('status', 'Completed')
            ->whereNotNull('estimated_hours')
            ->where('estimated_hours', '>', 0)
            ->get()
            ->filter(fn ($t) => (int) ($t->linked_minutes ?? 0) > 0);

        $groups = [];
        foreach ($completed->groupBy('task_type') as $type => $tasks) {
            if ($tasks->count() < self::MIN_COMPARABLE_TASKS_FOR_EFFORT) {
                continue;
            }
            $ratios = $tasks->map(fn ($t) => ((float) $t->linked_minutes) / ((float) $t->estimated_hours * 60))
                ->sort()
                ->values()
                ->all();

            $count = count($ratios);
            $mid = intdiv($count, 2);
            $median = $count % 2 === 0 ? ($ratios[$mid - 1] + $ratios[$mid]) / 2 : $ratios[$mid];
            $median = round(max(0.25, min(4.0, $median)), 2);

            $groups[] = [
                'task_type' => $type,
                'sample_size' => $count,
                'median_ratio' => $median,
                'suggestion' => $median > 1.15
                    ? "Your {$count} comparable {$type} tasks took a median of {$median}× their estimate. Consider allowing more buffer time."
                    : ($median < 0.85
                        ? "Your {$count} comparable {$type} tasks took a median of {$median}× their estimate."
                        : "Your {$count} comparable {$type} tasks closely matched their original estimates (median {$median}×)."),
            ];
        }

        return [
            'min_sample_size' => self::MIN_COMPARABLE_TASKS_FOR_EFFORT,
            'comparable_tasks_total' => $completed->count(),
            'has_sufficient_data' => $groups !== [],
            'by_task_type' => $groups,
        ];
    }
}
