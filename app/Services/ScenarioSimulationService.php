<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Stateless, side-effect-free What-If academic scenario simulator.
 * Reuses AvailabilityService, WorkloadForecastService, and ReviewQueueService
 * against isolated in-memory copies using one shared reference timestamp.
 */
final class ScenarioSimulationService
{
    public function __construct(
        private readonly AvailabilityService $availabilityService,
        private readonly WorkloadForecastService $forecastService,
        private readonly ReviewQueueService $reviewQueueService,
    ) {}

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function simulate(
        User $user,
        int $days = 7,
        array $overrides = [],
        ?CarbonImmutable $now = null,
    ): array {
        $now ??= CarbonImmutable::now();
        $days = max(1, min(14, $days));
        $start = $now->startOfDay();
        $end = $start->addDays($days - 1)->startOfDay();

        // Load isolated baseline snapshot ONCE
        $prefs = $this->availabilityService->preferencesFor($user);
        $baseWindows = $this->availabilityService->windowsForPeriod($user, $start, $end, true, $now);

        $activeTasks = $user->tasks()
            ->with('subject:id,name,code,color,archived_at')
            ->where('status', '!=', 'Completed')
            ->whereHas('subject', fn ($q) => $q->whereNull('archived_at'))
            ->whereDate('due_date', '<=', $end->toDateString())
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->map(fn ($t) => [
                'id' => 'task-'.$t->id,
                'source_task_id' => $t->id,
                'title' => $t->title,
                'subject_code' => $t->subject?->code ?? 'GEN',
                'task_type' => $t->task_type,
                'priority' => $t->priority,
                'difficulty' => $t->difficulty,
                'due_date' => $t->due_date?->toDateString(),
                'progress' => (int) $t->progress,
                'estimated_hours' => $t->estimated_hours !== null ? (float) $t->estimated_hours : null,
                'remaining_minutes' => $this->forecastService->remainingMinutes($t),
                'is_hypothetical' => false,
            ])
            ->values()
            ->all();

        $lockedMinutes = (int) $user->studyBlocks()
            ->where('status', 'scheduled')
            ->where('is_locked', true)
            ->whereBetween('scheduled_start', [$start->startOfDay(), $end->endOfDay()])
            ->whereHas('subject', fn ($q) => $q->whereNull('archived_at'))
            ->sum('planned_minutes');

        $scheduledMinutes = (int) $user->studyBlocks()
            ->where('status', 'scheduled')
            ->whereBetween('scheduled_start', [$start->startOfDay(), $end->endOfDay()])
            ->whereHas('subject', fn ($q) => $q->whereNull('archived_at'))
            ->sum('planned_minutes');

        $reviewQueue = $this->reviewQueueService->build($user, null, null, null, 'scheduled', $now);
        $baseReviewMinutes = (int) $reviewQueue['counts']['estimated_minutes'];

        $baseDailyLimit = (int) $prefs->max_daily_study_minutes;
        $baseBlockMin = max(1, (int) $prefs->preferred_block_minutes);
        $baseBreakMin = max(0, (int) $prefs->break_minutes);
        $baseReservePct = max(0, min(50, (int) $prefs->flexibility_reserve_percent));

        // 1. Evaluate Baseline
        $baseline = $this->evaluateSnapshot(
            $start,
            $end,
            $now,
            $baseWindows,
            $activeTasks,
            $baseReviewMinutes,
            $lockedMinutes,
            $scheduledMinutes,
            $baseDailyLimit,
            $baseBlockMin,
            $baseBreakMin,
            $baseReservePct,
        );

        // 2. Apply validated overrides to an isolated in-memory copy
        $simWindows = $baseWindows;
        $unavailableDates = array_values(array_unique($overrides['unavailable_dates'] ?? []));
        foreach ($unavailableDates as $d) {
            if (isset($simWindows[$d])) {
                $simWindows[$d] = [];
            }
        }

        $extraDailyMinutes = (int) ($overrides['extra_daily_minutes'] ?? 0);
        if ($extraDailyMinutes !== 0) {
            foreach ($simWindows as $dateStr => $intervals) {
                if (in_array($dateStr, $unavailableDates, true)) {
                    continue;
                }
                if ($extraDailyMinutes > 0) {
                    // Add hypothetical block time cleanly without mutating DB availability
                    $simWindows[$dateStr] = $this->availabilityService->mergeIntervals([
                        ...$intervals,
                        [0, min(1440, $this->availabilityService->totalMinutes($intervals) + $extraDailyMinutes)],
                    ]);
                } else {
                    $target = max(0, $this->availabilityService->totalMinutes($intervals) + $extraDailyMinutes);
                    $simWindows[$dateStr] = $target > 0 ? [[0, $target]] : [];
                }
            }
        }

        $simDailyLimit = isset($overrides['daily_study_limit_override'])
            ? (int) $overrides['daily_study_limit_override']
            : $baseDailyLimit;

        $taskOverrides = collect($overrides['task_overrides'] ?? [])->keyBy('task_id');
        $simTasks = [];
        foreach ($activeTasks as $t) {
            $ov = $taskOverrides->get($t['source_task_id']);
            if ($ov && ! empty($ov['exclude'])) {
                continue;
            }
            if ($ov) {
                if (! empty($ov['due_date'])) {
                    $t['due_date'] = $ov['due_date'];
                }
                if (array_key_exists('estimated_hours', $ov) && $ov['estimated_hours'] !== null) {
                    $t['estimated_hours'] = (float) $ov['estimated_hours'];
                    $remPct = max(0, min(100, 100 - (int) $t['progress']));
                    $t['remaining_minutes'] = (int) ceil($t['estimated_hours'] * 60 * $remPct / 100);
                }
                if (! empty($ov['priority'])) {
                    $t['priority'] = $ov['priority'];
                }
                if (! empty($ov['difficulty'])) {
                    $t['difficulty'] = $ov['difficulty'];
                }
            }
            if ($t['due_date'] === null || $t['due_date'] <= $end->toDateString()) {
                $simTasks[] = $t;
            }
        }

        foreach (($overrides['added_tasks'] ?? []) as $i => $added) {
            $estHours = (float) $added['estimated_hours'];
            $dueStr = $added['due_date'];
            if ($dueStr <= $end->toDateString()) {
                $simTasks[] = [
                    'id' => 'sim-'.($i + 1),
                    'source_task_id' => null,
                    'title' => $added['title'],
                    'subject_code' => $added['subject_code'] ?? 'SIM',
                    'task_type' => $added['task_type'] ?? 'Assignment',
                    'priority' => $added['priority'] ?? 'Medium',
                    'difficulty' => $added['difficulty'] ?? 'Moderate',
                    'due_date' => $dueStr,
                    'progress' => 0,
                    'estimated_hours' => $estHours,
                    'remaining_minutes' => (int) ceil($estHours * 60),
                    'is_hypothetical' => true,
                ];
            }
        }

        usort($simTasks, fn (array $a, array $b) => strcmp($a['due_date'] ?? '9999-99-99', $b['due_date'] ?? '9999-99-99') ?: strcmp($a['id'], $b['id']));

        $simReviewMinutes = max(0, $baseReviewMinutes + (int) ($overrides['extra_review_minutes'] ?? 0));

        $simulated = $this->evaluateSnapshot(
            $start,
            $end,
            $now,
            $simWindows,
            $simTasks,
            $simReviewMinutes,
            $lockedMinutes,
            $scheduledMinutes,
            $simDailyLimit,
            $baseBlockMin,
            $baseBreakMin,
            $baseReservePct,
        );

        $delta = [
            'required_minutes' => $simulated['total_required_minutes'] - $baseline['total_required_minutes'],
            'usable_capacity_minutes' => $simulated['usable_capacity_minutes'] - $baseline['usable_capacity_minutes'],
            'utilization_percent' => ($simulated['utilization_percent'] !== null && $baseline['utilization_percent'] !== null)
                ? round($simulated['utilization_percent'] - $baseline['utilization_percent'], 1)
                : null,
            'shortfall_minutes' => $simulated['capacity_shortfall_minutes'] - $baseline['capacity_shortfall_minutes'],
            'shortfall_tasks_count' => count($simulated['deadline_shortfalls']) - count($baseline['deadline_shortfalls']),
            'review_minutes' => $simulated['review_workload_minutes'] - $baseline['review_workload_minutes'],
        ];

        return [
            'algorithm_version' => AdaptiveSchedulerService::ALGORITHM_VERSION,
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'days' => $days,
            'is_simulation' => true,
            'mutated_records' => false,
            'baseline' => $baseline,
            'simulated' => $simulated,
            'delta' => $delta,
            'recommendations' => $this->buildRecommendations($baseline, $simulated, $delta),
        ];
    }

    /**
     * Pure evaluator sharing identical capacity & cumulative deadline rules with WorkloadForecastService.
     *
     * @param  array<string, array<int, array{0: int, 1: int}>>  $windows
     * @param  array<int, array<string, mixed>>  $tasks
     * @return array<string, mixed>
     */
    private function evaluateSnapshot(
        CarbonImmutable $start,
        CarbonImmutable $end,
        CarbonImmutable $now,
        array $windows,
        array $tasks,
        int $reviewMinutes,
        int $lockedMinutes,
        int $scheduledMinutes,
        int $dailyLimit,
        int $preferredBlock,
        int $breakMinutes,
        int $reservePct,
    ): array {
        $breakRatio = $preferredBlock / ($preferredBlock + $breakMinutes);
        $reserveFactor = (100 - $reservePct) / 100;

        $dailyUsable = [];
        $grossTotal = 0;
        $usableTotal = 0;

        foreach ($windows as $dateStr => $intervals) {
            $gross = $this->availabilityService->totalMinutes($intervals);
            $afterBreaks = (int) floor($gross * $breakRatio);
            $capped = min($afterBreaks, $dailyLimit);
            $usable = $gross > 0 ? (int) floor($capped * $reserveFactor) : 0;

            $grossTotal += $gross;
            $usableTotal += $usable;
            $dailyUsable[$dateStr] = $usable;
        }

        $taskWorkload = 0;
        $overdueWorkload = 0;
        $missingCount = 0;
        $cumulativeRequired = 0;
        $shortfalls = [];

        foreach ($tasks as $t) {
            $rem = $t['remaining_minutes'];
            if ($rem === null) {
                $missingCount++;

                continue;
            }
            if ($rem <= 0) {
                continue;
            }

            $taskWorkload += $rem;
            $dueStr = $t['due_date'];
            $isOverdue = $dueStr !== null && $dueStr < $now->toDateString();
            if ($isOverdue) {
                $overdueWorkload += $rem;
            }

            $cutoffStr = ($dueStr === null || $dueStr < $start->toDateString()) ? $start->toDateString() : $dueStr;
            $capUpToDue = 0;
            foreach ($dailyUsable as $d => $u) {
                if ($d <= $cutoffStr) {
                    $capUpToDue += $u;
                }
            }

            $cumulativeRequired += $rem;
            if ($cumulativeRequired > $capUpToDue) {
                $shortfalls[] = [
                    'id' => $t['id'],
                    'title' => $t['title'],
                    'subject_code' => $t['subject_code'],
                    'due_date' => $dueStr,
                    'is_overdue' => $isOverdue,
                    'is_hypothetical' => $t['is_hypothetical'],
                    'required_minutes_cumulative' => $cumulativeRequired,
                    'available_minutes_before_due' => $capUpToDue,
                    'shortfall_minutes' => $cumulativeRequired - $capUpToDue,
                ];
            }
        }

        $totalRequired = $taskWorkload + $reviewMinutes;
        $shortfall = max(0, $totalRequired - $usableTotal);
        $remainingCap = max(0, $usableTotal - $totalRequired);
        $utilization = $usableTotal > 0 ? round(($totalRequired / $usableTotal) * 100, 1) : null;

        $classification = match (true) {
            $usableTotal === 0 => 'No Available Capacity',
            $missingCount > 0 && $totalRequired === 0 => 'Insufficient Estimates',
            $utilization > 100 => 'Overloaded',
            $utilization > 80 => 'Limited Flexibility',
            default => 'Manageable',
        };

        return [
            'gross_available_minutes' => $grossTotal,
            'usable_capacity_minutes' => $usableTotal,
            'task_workload_minutes' => $taskWorkload,
            'review_workload_minutes' => $reviewMinutes,
            'total_required_minutes' => $totalRequired,
            'overdue_workload_minutes' => $overdueWorkload,
            'locked_minutes' => $lockedMinutes,
            'scheduled_minutes' => $scheduledMinutes,
            'unallocated_minutes' => max(0, $totalRequired - $scheduledMinutes),
            'remaining_capacity_minutes' => $remainingCap,
            'capacity_shortfall_minutes' => $shortfall,
            'utilization_percent' => $utilization,
            'classification' => $classification,
            'missing_estimates_count' => $missingCount,
            'deadline_shortfalls' => $shortfalls,
            'task_count' => count($tasks),
        ];
    }

    /**
     * @param  array<string, mixed>  $baseline
     * @param  array<string, mixed>  $simulated
     * @param  array<string, mixed>  $delta
     * @return array<int, string>
     */
    private function buildRecommendations(array $baseline, array $simulated, array $delta): array
    {
        $notes = [];

        if ($delta['required_minutes'] > 0) {
            $notes[] = 'This scenario increases total required study time by '.$this->fmt($delta['required_minutes']).'.';
        } elseif ($delta['required_minutes'] < 0) {
            $notes[] = 'This scenario reduces total required study time by '.$this->fmt(abs($delta['required_minutes'])).'.';
        }

        if ($delta['usable_capacity_minutes'] < 0) {
            $notes[] = 'Usable study capacity drops by '.$this->fmt(abs($delta['usable_capacity_minutes'])).'.';
        } elseif ($delta['usable_capacity_minutes'] > 0) {
            $notes[] = 'Adding availability increases usable capacity by '.$this->fmt($delta['usable_capacity_minutes']).'.';
        }

        if ($simulated['usable_capacity_minutes'] === 0) {
            $notes[] = 'No usable capacity remains in this scenario — restore study windows before accepting any plan.';
        } elseif ($delta['shortfall_minutes'] > 0) {
            $notes[] = 'Overall shortfall grows by '.$this->fmt($delta['shortfall_minutes']).' beyond usable capacity.';
        } elseif ($delta['shortfall_minutes'] < 0) {
            $notes[] = 'Overall shortfall shrinks by '.$this->fmt(abs($delta['shortfall_minutes'])).'.';
        }

        if ($simulated['classification'] === 'Manageable' && count($simulated['deadline_shortfalls']) > 0) {
            $notes[] = 'Total horizon capacity looks manageable, but '.count($simulated['deadline_shortfalls']).' task(s) face short-term deadline shortfalls.';
        }

        if ($delta['shortfall_tasks_count'] > 0) {
            $notes[] = $delta['shortfall_tasks_count'].' additional task(s) may miss capacity before their due date under greedy-v1.';
        }

        if ($notes === []) {
            $notes[] = 'No net workload or capacity change compared to your current baseline.';
        }

        return $notes;
    }

    private function fmt(int $mins): string
    {
        if ($mins < 60) {
            return "{$mins}m";
        }
        $h = intdiv($mins, 60);
        $m = $mins % 60;

        return $m === 0 ? "{$h}h" : "{$h}h {$m}m";
    }
}
