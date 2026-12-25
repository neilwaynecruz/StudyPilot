<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Evaluates the student's current schedule recovery status calmly and transparently.
 */
final class RecoveryAssessmentService
{
    public const STATUS_LABELS = [
        'on_track' => 'On track',
        'needs_rescheduling' => 'Needs a small shift',
        'recovery_recommended' => 'Time to catch up',
        'high_workload' => 'Heavy week',
        'deadline_at_risk' => 'Tight deadlines',
        'no_available_time' => 'No study hours set',
    ];

    public function __construct(
        private readonly MissedBlockDetectionService $detectionService,
        private readonly RemainingWorkloadService $remainingWorkloadService,
        private readonly WorkloadForecastService $forecastService,
        private readonly AcademicRiskService $academicRiskService,
        private readonly ReviewQueueService $reviewQueueService,
        private readonly ?KnowledgeGapService $knowledgeGapService = null,
    ) {}

    /**
     * Build a complete, explainable recovery assessment for the requested planning horizon.
     *
     * @param  array<string, mixed>  $precomputed
     * @return array<string, mixed>
     */
    public function assess(User $user, int $days = 7, ?CarbonImmutable $now = null, array $precomputed = []): array
    {
        $now ??= CarbonImmutable::now();
        $days = max(1, min(14, $days));
        $start = $now->startOfDay();

        $detection = $precomputed['detection'] ?? $this->detectionService->detectForUser($user, $days, $now);
        $forecast = $precomputed['forecast'] ?? $this->forecastService->forecastForPeriod($user, $start, $days, $now);
        $academicRisk = $precomputed['academic_risk'] ?? $this->academicRiskService->evaluateForUser($user);
        $reviewQueue = $precomputed['review_queue'] ?? $this->reviewQueueService->build($user, null, null, null, 'scheduled', $now);

        // Compute non-double-counted remaining workload across active tasks due within horizon (or overdue)
        $endDate = $start->addDays($days - 1)->toDateString();
        $activeTasks = isset($precomputed['active_tasks'])
            ? $precomputed['active_tasks']->filter(fn ($t) => $t->due_date && $t->due_date->toDateString() <= $endDate)->sortBy('due_date')->values()
            : $user->tasks()
                ->with(['subject:id,name,code,color,archived_at', 'subtasks', 'studySessions'])
                ->where('status', '!=', 'Completed')
                ->whereHas('subject', fn ($q) => $q->whereNull('archived_at'))
                ->whereDate('due_date', '<=', $endDate)
                ->orderBy('due_date')
                ->get();

        $trueRemainingMinutes = 0;
        $missingEstimateCount = 0;
        $taskWorkloads = [];
        foreach ($activeTasks as $task) {
            $ev = $this->remainingWorkloadService->evaluateTask($task);
            if ($ev['missing_estimate']) {
                $missingEstimateCount++;
            } else {
                $trueRemainingMinutes += (int) $ev['remaining_minutes'];
            }
            $taskWorkloads[] = [
                'task_id' => $task->id,
                'title' => $task->title,
                'subject_code' => $task->subject?->code,
                'due_date' => $task->due_date?->toDateString(),
                'priority' => $task->priority,
                'remaining_minutes' => $ev['remaining_minutes'],
                'effective_progress_percent' => $ev['effective_progress_percent'],
                'logged_session_minutes' => $ev['logged_session_minutes'],
            ];
        }

        // Optional Phase 11 topic priorities (reuse precomputed count on Dashboard to avoid duplicate gap scans)
        if (array_key_exists('topic_priorities', $precomputed)) {
            $topicPriorities = $precomputed['topic_priorities'];
            $topicPrioritiesCount = (int) ($precomputed['topic_priorities_count'] ?? count($topicPriorities));
        } else {
            $gapService = $this->knowledgeGapService ?? app(KnowledgeGapService::class);
            $gapData = $gapService->analyzeForUser($user, null, $now);
            $topicPriorities = array_slice($gapData['gaps'], 0, 4);
            $topicPrioritiesCount = count($topicPriorities);
        }

        $actionableCount = $detection['counts']['actionable_missed'] + $detection['counts']['partially_completed'];
        $shortfallMinutes = $detection['total_actionable_shortfall_minutes'];
        $usableCapacity = (int) $forecast['usable_capacity_minutes'];
        $utilization = $usableCapacity > 0 ? round(($trueRemainingMinutes / $usableCapacity) * 100, 1) : null;
        $deadlineShortfallsCount = count($forecast['deadline_shortfalls']);

        $status = $this->classifyStatus(
            $actionableCount,
            $shortfallMinutes,
            $trueRemainingMinutes,
            $usableCapacity,
            $utilization,
            $deadlineShortfallsCount
        );

        $recommendedStrategy = $this->recommendStrategy(
            $status,
            $deadlineShortfallsCount,
            $utilization,
            $actionableCount,
            $topicPrioritiesCount
        );

        $explanation = $this->buildExplanation(
            $status,
            $actionableCount,
            $shortfallMinutes,
            $trueRemainingMinutes,
            $usableCapacity,
            $deadlineShortfallsCount,
            $detection['counts']['completed_outside_block']
        );

        return [
            'assessed_at' => $now->toIso8601String(),
            'timezone' => config('app.timezone', 'Asia/Manila'),
            'horizon_days' => $days,
            'status' => $status,
            'status_label' => self::STATUS_LABELS[$status],
            'needs_recovery' => $status !== 'on_track',
            'recommended_strategy' => $recommendedStrategy,
            'explanation' => $explanation,
            'summary' => [
                'actionable_missed_count' => $detection['counts']['actionable_missed'],
                'partially_completed_count' => $detection['counts']['partially_completed'],
                'total_needing_attention' => $actionableCount,
                'completed_outside_block_count' => $detection['counts']['completed_outside_block'],
                'missed_shortfall_minutes' => $shortfallMinutes,
                'true_remaining_workload_minutes' => $trueRemainingMinutes,
                'usable_capacity_minutes' => $usableCapacity,
                'already_scheduled_minutes' => (int) $forecast['already_scheduled_minutes'],
                'utilization_percent' => $utilization,
                'deadline_shortfalls_count' => $deadlineShortfallsCount,
                'missing_estimate_tasks_count' => $missingEstimateCount,
                'due_flashcards_count' => (int) $reviewQueue['counts']['included_today'],
                'due_flashcards_minutes' => (int) $reviewQueue['counts']['estimated_minutes'],
                'has_availability_configured' => (bool) $forecast['has_availability_configured'],
            ],
            'academic_risk' => $academicRisk,
            'deadline_shortfalls' => $forecast['deadline_shortfalls'],
            'missing_estimate_tasks' => $forecast['missing_estimate_tasks'],
            'missed_blocks' => array_merge($detection['actionable_missed'], $detection['partially_completed']),
            'completed_outside_block' => $detection['completed_outside_block'],
            'in_progress_blocks' => $detection['in_progress'],
            'upcoming_blocks_count' => $detection['counts']['upcoming'],
            'task_workloads' => $taskWorkloads,
            'topic_priorities' => $topicPriorities,
            'preferences' => $forecast['preferences'],
        ];
    }

    private function classifyStatus(
        int $actionableCount,
        int $shortfallMinutes,
        int $trueRemainingMinutes,
        int $usableCapacity,
        ?float $utilization,
        int $deadlineShortfallsCount,
    ): string {
        if (($trueRemainingMinutes > 0 || $actionableCount > 0) && $usableCapacity <= 0) {
            return 'no_available_time';
        }

        if ($deadlineShortfallsCount > 0) {
            return 'deadline_at_risk';
        }

        if ($utilization !== null && $utilization > 100) {
            return 'high_workload';
        }

        if ($actionableCount >= 2 || $shortfallMinutes >= 60) {
            return 'recovery_recommended';
        }

        if ($actionableCount === 1) {
            return 'needs_rescheduling';
        }

        return 'on_track';
    }

    private function recommendStrategy(
        string $status,
        int $deadlineShortfallsCount,
        ?float $utilization,
        int $actionableCount,
        int $topicGapsCount,
    ): string {
        if ($status === 'deadline_at_risk' || $deadlineShortfallsCount > 0) {
            return 'deadline_first';
        }

        if ($status === 'high_workload' || ($utilization !== null && $utilization > 85)) {
            return 'focused';
        }

        if ($actionableCount >= 3 && ($utilization === null || $utilization <= 65)) {
            return 'light';
        }

        if ($topicGapsCount >= 2 && $actionableCount === 0) {
            return 'focused';
        }

        return 'balanced';
    }

    private function buildExplanation(
        string $status,
        int $actionableCount,
        int $shortfallMinutes,
        int $trueRemainingMinutes,
        int $usableCapacity,
        int $deadlineShortfallsCount,
        int $completedOutsideCount,
    ): string {
        $outsideNote = $completedOutsideCount > 0
            ? " {$completedOutsideCount} skipped session(s) were ignored because you already finished the task."
            : '';

        return match ($status) {
            'no_available_time' => 'You haven’t set open study hours for this week yet. Add your hours in Settings so StudyPilot can suggest times.'.$outsideNote,
            'deadline_at_risk' => "{$deadlineShortfallsCount} upcoming deadline(s) need more time than you have open before they’re due. Pick a catch-up plan below to protect what’s due first.".$outsideNote,
            'high_workload' => 'You have '.$this->fmt($trueRemainingMinutes).' of work left and '.$this->fmt($usableCapacity).' of free study time. Pick a plan below to focus on what matters most.'.$outsideNote,
            'recovery_recommended' => "You missed {$actionableCount} study time(s) (".$this->fmt($shortfallMinutes).' left). You have room to move them into this week.'.$outsideNote,
            'needs_rescheduling' => 'You missed 1 study time ('.$this->fmt($shortfallMinutes).'), and you have space this week to move it easily.'.$outsideNote,
            default => 'You’re on track — nothing needs to be rescheduled right now.'.$outsideNote,
        };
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
