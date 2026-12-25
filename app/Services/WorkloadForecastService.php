<?php

namespace App\Services;

use App\Models\StudyBlock;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class WorkloadForecastService
{
    public function __construct(
        private readonly AvailabilityService $availabilityService,
    ) {}

    /**
     * Remaining estimated effort in minutes.
     *
     * Returns 0 for completed tasks, and null when estimated_hours is missing/<=0 so callers
     * report missing estimates transparently instead of pretending effort is zero.
     */
    public function remainingMinutes(Task $task): ?int
    {
        if ($task->status === 'Completed' || (int) $task->progress >= 100) {
            return 0;
        }

        if ($task->estimated_hours === null || (float) $task->estimated_hours <= 0) {
            return null;
        }

        $totalMinutes = (float) $task->estimated_hours * 60;
        $remainingPct = max(0, min(100, 100 - (int) $task->progress));

        return (int) ceil($totalMinutes * $remainingPct / 100);
    }

    /**
     * Build a deadline-aware workload forecast for the requested planning period (1..28 days).
     *
     * @param  Collection<int, StudyBlock>|null  $preloadedBlocks
     * @param  Collection<int, Task>|null  $preloadedTasks
     * @return array<string, mixed>
     */
    public function forecastForPeriod(
        User $user,
        ?CarbonImmutable $startDate = null,
        int $days = 7,
        ?CarbonImmutable $now = null,
        ?Collection $preloadedBlocks = null,
        ?Collection $preloadedTasks = null,
    ): array {
        $now ??= CarbonImmutable::now();
        $days = max(1, min(28, $days));
        $start = ($startDate ?? $now)->startOfDay();
        $end = $start->addDays($days - 1)->startOfDay();

        $prefs = $this->availabilityService->preferencesFor($user);
        $meta = $this->availabilityService->windowsForPeriodWithMeta($user, $start, $end, true, $now);
        $hasAvailabilityConfigured = $meta['has_availability'];
        $windows = $meta['windows'];

        $dailyCapacity = [];
        $grossTotal = 0;
        $usableTotal = 0;

        foreach ($windows as $dateStr => $intervals) {
            $gross = $this->availabilityService->totalMinutes($intervals);
            $usable = $this->availabilityService->usableDailyMinutes($gross, $prefs);
            $grossTotal += $gross;
            $usableTotal += $usable;
            $dailyCapacity[$dateStr] = [
                'date' => $dateStr,
                'gross_minutes' => $gross,
                'usable_minutes' => $usable,
                'scheduled_minutes' => 0,
            ];
        }

        // Accepted future scheduled blocks in window (tracked separately so we never double-count)
        $windowStart = $start->startOfDay();
        $windowEnd = $end->endOfDay();
        $scheduledBlocks = $preloadedBlocks !== null
            ? $preloadedBlocks->filter(fn ($b) => $b->status === 'scheduled'
                && $b->scheduled_start
                && $b->scheduled_start->betweenIncluded($windowStart, $windowEnd))
            : $user->studyBlocks()
                ->where('status', 'scheduled')
                ->whereBetween('scheduled_start', [$windowStart, $windowEnd])
                ->whereHas('subject', fn ($q) => $q->whereNull('archived_at'))
                ->get();

        $alreadyScheduledMinutes = 0;
        foreach ($scheduledBlocks as $block) {
            $d = $block->scheduled_start->toDateString();
            if (isset($dailyCapacity[$d])) {
                $dailyCapacity[$d]['scheduled_minutes'] += (int) $block->planned_minutes;
            }
            $alreadyScheduledMinutes += (int) $block->planned_minutes;
        }

        // Active tasks from non-archived subjects due on or before the horizon end (including overdue)
        $endDateStr = $end->toDateString();
        $activeTasks = $preloadedTasks !== null
            ? $preloadedTasks
                ->filter(fn (Task $t) => $t->status !== 'Completed' && $t->due_date && $t->due_date->toDateString() <= $endDateStr)
                ->sort(fn (Task $a, Task $b) => strcmp($a->due_date->toDateString(), $b->due_date->toDateString()) ?: ($a->id <=> $b->id))
                ->values()
            : $user->tasks()
                ->with('subject')
                ->where('status', '!=', 'Completed')
                ->whereHas('subject', fn ($q) => $q->whereNull('archived_at'))
                ->whereDate('due_date', '<=', $endDateStr)
                ->orderBy('due_date')
                ->orderBy('id')
                ->get();

        $estimatedWorkload = 0;
        $overdueWorkload = 0;
        $missingEstimateTasks = [];
        $cumulativeRequired = 0;
        $deadlineShortfalls = [];

        foreach ($activeTasks as $task) {
            $rem = $this->remainingMinutes($task);
            if ($rem === null) {
                $missingEstimateTasks[] = [
                    'task_id' => $task->id,
                    'title' => $task->title,
                    'subject_code' => $task->subject?->code,
                    'due_date' => $task->due_date?->toDateString(),
                ];

                continue;
            }

            if ($rem === 0) {
                continue;
            }

            $estimatedWorkload += $rem;
            $dueStr = $task->due_date?->toDateString();
            $isOverdue = $dueStr !== null && $dueStr < $now->toDateString();

            if ($isOverdue) {
                $overdueWorkload += $rem;
            }

            // Cumulative capacity up to and including task due date (or start date if overdue)
            $cutoffStr = ($dueStr === null || $dueStr < $start->toDateString()) ? $start->toDateString() : $dueStr;
            $capUpToDue = 0;
            foreach ($dailyCapacity as $d => $info) {
                if ($d <= $cutoffStr) {
                    $capUpToDue += $info['usable_minutes'];
                }
            }

            $cumulativeRequired += $rem;
            if ($cumulativeRequired > $capUpToDue) {
                $deadlineShortfalls[] = [
                    'task_id' => $task->id,
                    'title' => $task->title,
                    'subject_code' => $task->subject?->code,
                    'due_date' => $dueStr,
                    'is_overdue' => $isOverdue,
                    'required_minutes_cumulative' => $cumulativeRequired,
                    'available_minutes_before_due' => $capUpToDue,
                    'shortfall_minutes' => $cumulativeRequired - $capUpToDue,
                    'reason' => $isOverdue
                        ? "This overdue task has {$this->fmtMin($rem)} left. You have {$this->fmtMin($capUpToDue)} to study today."
                        : "By {$dueStr}, {$this->fmtMin($cumulativeRequired)} of work is due, with {$this->fmtMin($capUpToDue)} available to study ({$this->fmtMin($cumulativeRequired - $capUpToDue)} more needed).",
                ];
            }
        }

        $unallocatedWorkload = max(0, $estimatedWorkload - $alreadyScheduledMinutes);
        $remainingFlexibility = max(0, $usableTotal - $estimatedWorkload);
        // Uncapped utilization so overload (>100%) stays visibly explicit
        $utilization = $usableTotal > 0 ? round(($estimatedWorkload / $usableTotal) * 100, 1) : null;

        $classification = match (true) {
            ! $hasAvailabilityConfigured || $usableTotal === 0 => 'No Available Capacity',
            count($missingEstimateTasks) > 0 && $estimatedWorkload === 0 => 'Insufficient Estimates',
            $utilization > 100 => 'Overloaded',
            $utilization > 80 => 'Limited Flexibility',
            default => 'Manageable',
        };

        $explanation = match ($classification) {
            'No Available Capacity' => 'No study time is available for these dates. Add study hours to see what fits.',
            'Insufficient Estimates' => count($missingEstimateTasks).' open tasks need time estimates before StudyPilot can add up your workload.',
            'Overloaded' => "You have {$this->fmtMin($estimatedWorkload)} of work and {$this->fmtMin($usableTotal)} to study. Set aside more time or adjust your priorities.",
            'Limited Flexibility' => "Your work fits, with {$this->fmtMin($remainingFlexibility)} of study time to spare.",
            default => count($deadlineShortfalls) > 0
                ? 'Your work fits overall. Still, '.count($deadlineShortfalls).' tasks may need more time before they’re due.'
                : "Your work fits, with {$this->fmtMin($remainingFlexibility)} of study time to spare.",
        };

        if (count($missingEstimateTasks) > 0 && $estimatedWorkload > 0) {
            $explanation .= ' This estimate leaves out '.count($missingEstimateTasks).' tasks that don’t have time estimates.';
        }

        return [
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'days' => $days,
            'has_availability_configured' => $hasAvailabilityConfigured,
            'gross_available_minutes' => $grossTotal,
            'usable_capacity_minutes' => $usableTotal,
            'already_scheduled_minutes' => $alreadyScheduledMinutes,
            'estimated_workload_minutes' => $estimatedWorkload,
            'overdue_workload_minutes' => $overdueWorkload,
            'unallocated_workload_minutes' => $unallocatedWorkload,
            'remaining_flexibility_minutes' => $remainingFlexibility,
            'utilization_percent' => $utilization,
            'classification' => $classification,
            'explanation' => $explanation,
            'deadline_shortfalls' => $deadlineShortfalls,
            'missing_estimate_tasks' => $missingEstimateTasks,
            'daily' => array_values($dailyCapacity),
            'preferences' => [
                'preferred_block_minutes' => $prefs->preferred_block_minutes,
                'min_block_minutes' => $prefs->min_block_minutes,
                'max_block_minutes' => $prefs->max_block_minutes,
                'break_minutes' => $prefs->break_minutes,
                'max_daily_study_minutes' => $prefs->max_daily_study_minutes,
                'flexibility_reserve_percent' => $prefs->flexibility_reserve_percent,
            ],
        ];
    }

    private function fmtMin(int $mins): string
    {
        if ($mins < 60) {
            return "{$mins}m";
        }
        $h = intdiv($mins, 60);
        $m = $mins % 60;

        return $m === 0 ? "{$h}h" : "{$h}h {$m}m";
    }
}
