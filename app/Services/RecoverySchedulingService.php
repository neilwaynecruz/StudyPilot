<?php

namespace App\Services;

use App\Models\RecoveryPlan;
use App\Models\StudyBlock;
use App\Models\StudyPreference;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Generates deterministic, explainable recovery schedule previews across 4 strategies
 * by extending AdaptiveSchedulerService (single scheduling core, zero weakened hard constraints),
 * and executes student-controlled approval, rejection, history, and outcome tracking.
 */
final class RecoverySchedulingService
{
    public const ALGORITHM_VERSION = 'recovery-v1';

    /** @var array<string, array{label: string, tagline: string}> */
    public const STRATEGY_META = [
        'balanced' => [
            'label' => 'Balanced Recovery',
            'tagline' => 'Spreads remaining work evenly across your open days without overloading any single evening.',
        ],
        'deadline_first' => [
            'label' => 'Deadline-First Recovery',
            'tagline' => 'Front-loads nearest due dates and overdue tasks first to protect tight deadlines.',
        ],
        'light' => [
            'label' => 'Light Recovery',
            'tagline' => 'Uses shorter sessions, extra break cushions, and a gentler daily cap to ease back in smoothly.',
        ],
        'focused' => [
            'label' => 'Focused Recovery',
            'tagline' => 'Prioritizes highest-impact tasks and weak topics with deeper blocks and minimal subject switching.',
        ],
    ];

    public function __construct(
        private readonly AdaptiveSchedulerService $scheduler,
        private readonly AvailabilityService $availabilityService,
        private readonly RecoveryAssessmentService $assessmentService,
        private readonly RemainingWorkloadService $remainingWorkloadService,
    ) {}

    /**
     * Generate a non-destructive preview for a single recovery strategy.
     *
     * @param  array<string, mixed>|null  $precomputedAssessment
     * @return array<string, mixed>
     */
    public function previewStrategy(
        User $user,
        string $strategy = 'balanced',
        int $days = 7,
        ?CarbonImmutable $now = null,
        ?array $precomputedAssessment = null,
    ): array {
        if (! isset(self::STRATEGY_META[$strategy])) {
            throw ValidationException::withMessages(['strategy' => 'Unsupported recovery strategy.']);
        }

        $now ??= CarbonImmutable::now();
        $days = max(1, min(14, $days));
        $start = $now->startOfDay();
        $assessment = $precomputedAssessment ?? $this->assessmentService->assess($user, $days, $now);
        $prefs = $this->availabilityService->preferencesFor($user);

        // Map task_id -> oldest actionable missed block ID for lineage tracking
        $missedBlockByTask = [];
        $missedBlockIds = [];
        foreach ($assessment['missed_blocks'] as $mb) {
            $missedBlockIds[] = (int) $mb['id'];
            if (! empty($mb['task_id']) && ! isset($missedBlockByTask[$mb['task_id']])) {
                $missedBlockByTask[(int) $mb['task_id']] = (int) $mb['id'];
            }
        }

        // Phase 11 knowledge gap subject boosts for Focused strategy
        $gapSubjectBoosts = [];
        foreach ($assessment['topic_priorities'] ?? [] as $gap) {
            $sid = $gap['subject']['id'] ?? null;
            if ($sid) {
                $gapSubjectBoosts[(int) $sid] = max($gapSubjectBoosts[(int) $sid] ?? 0, 18);
            }
        }

        $options = $this->buildStrategyOptions(
            $strategy,
            $prefs,
            $assessment,
            $missedBlockByTask,
            $gapSubjectBoosts
        );

        $proposal = $this->scheduler->preview($user, $start, $days, true, $now, $options);

        // Attach lineage source block IDs onto proposed blocks where applicable
        $proposedBlocks = array_map(function (array $pb) use ($missedBlockByTask): array {
            $tid = $pb['task_id'] ?? null;
            $pb['rescheduled_from_block_id'] = ($tid && isset($missedBlockByTask[$tid]))
                ? $missedBlockByTask[$tid]
                : null;

            return $pb;
        }, $proposal['proposed_blocks']);

        // Original unlocked future blocks that would be replaced
        $replacedBlocks = ! empty($proposal['replaced_block_ids'])
            ? $user->studyBlocks()
                ->with(['subject:id,name,code,color', 'task:id,title', 'reviewer:id,topic'])
                ->whereIn('id', $proposal['replaced_block_ids'])
                ->orderBy('scheduled_start')
                ->get()
                ->map(fn (StudyBlock $b) => $this->scheduler->formatBlock($b))
                ->values()
                ->all()
            : [];

        // Build per-day before vs after comparison
        $dailyByDate = [];
        foreach ($proposal['forecast']['daily'] as $d) {
            $dailyByDate[$d['date']] = [
                'date' => $d['date'],
                'usable_capacity_minutes' => (int) $d['usable_minutes'],
                'original_minutes' => (int) $d['scheduled_minutes'],
                'preserved_minutes' => 0,
                'proposed_new_minutes' => 0,
                'proposed_total_minutes' => 0,
            ];
        }

        foreach ($proposal['preserved_blocks'] as $pb) {
            $d = $pb['date'];
            if (isset($dailyByDate[$d])) {
                $dailyByDate[$d]['preserved_minutes'] += (int) $pb['planned_minutes'];
                $dailyByDate[$d]['proposed_total_minutes'] += (int) $pb['planned_minutes'];
            }
        }

        $activeDays = [];
        foreach ($proposedBlocks as $pb) {
            $d = $pb['date'];
            $activeDays[$d] = true;
            if (isset($dailyByDate[$d])) {
                $dailyByDate[$d]['proposed_new_minutes'] += (int) $pb['planned_minutes'];
                $dailyByDate[$d]['proposed_total_minutes'] += (int) $pb['planned_minutes'];
            }
        }

        $dailyList = array_values($dailyByDate);
        $peakDaily = empty($dailyList) ? 0 : max(array_column($dailyList, 'proposed_total_minutes'));
        $activeDaysCount = count($activeDays);
        $totalProposedTotal = array_sum(array_column($dailyList, 'proposed_total_minutes'));
        $avgDaily = $activeDaysCount > 0 ? (int) round($proposal['allocated_minutes'] / $activeDaysCount) : 0;

        $unallocatedMinutes = (int) $proposal['unallocated_workload_minutes'];
        $unallocatedCount = count($proposal['unallocated_tasks']);
        $totalTasksInScope = count($assessment['task_workloads']);
        $deadlinesCovered = max(0, $totalTasksInScope - $unallocatedCount);
        $feasible = $unallocatedMinutes === 0 && (int) $assessment['summary']['usable_capacity_minutes'] > 0;

        $scheduleFingerprint = hash('sha256', json_encode([
            'v' => self::ALGORITHM_VERSION,
            'strategy' => $strategy,
            'base_fp' => $proposal['fingerprint'],
            'missed_ids' => $missedBlockIds,
        ]));

        $explanations = $this->buildPlanExplanations(
            $strategy,
            $assessment,
            $proposedBlocks,
            $proposal['preserved_blocks'],
            $replacedBlocks,
            $proposal['unallocated_tasks'],
            $dailyList,
            $feasible
        );

        return [
            'algorithm_version' => self::ALGORITHM_VERSION,
            'strategy' => $strategy,
            'strategy_label' => self::STRATEGY_META[$strategy]['label'],
            'strategy_tagline' => self::STRATEGY_META[$strategy]['tagline'],
            'is_recommended' => $assessment['recommended_strategy'] === $strategy,
            'period_start' => $proposal['period_start'],
            'period_end' => $proposal['period_end'],
            'schedule_fingerprint' => $scheduleFingerprint,
            'generated_at' => $now->toIso8601String(),
            'metrics' => [
                'planned_new_minutes' => (int) $proposal['allocated_minutes'],
                'total_scheduled_minutes' => $totalProposedTotal,
                'remaining_workload_minutes' => (int) $assessment['summary']['true_remaining_workload_minutes'],
                'unallocated_minutes' => $unallocatedMinutes,
                'blocks_count' => count($proposedBlocks),
                'preserved_locked_count' => count($proposal['preserved_blocks']),
                'replaced_unlocked_count' => count($replacedBlocks),
                'missed_addressed_count' => count($missedBlockIds),
                'peak_daily_minutes' => $peakDaily,
                'average_daily_minutes' => $avgDaily,
                'active_days_count' => $activeDaysCount,
                'deadlines_covered_count' => $deadlinesCovered,
                'deadlines_at_risk_count' => $unallocatedCount,
                'feasible' => $feasible,
            ],
            'daily_comparison' => $dailyList,
            'proposed_blocks' => $proposedBlocks,
            'preserved_blocks' => $proposal['preserved_blocks'],
            'replaced_blocks' => $replacedBlocks,
            'missed_blocks' => $assessment['missed_blocks'],
            'unallocated_tasks' => $proposal['unallocated_tasks'],
            'missing_estimate_tasks' => $proposal['missing_estimate_tasks'],
            'explanations' => $explanations,
            'replaced_block_ids' => $proposal['replaced_block_ids'],
            'missed_block_ids' => $missedBlockIds,
        ];
    }

    /**
     * Compare all 4 recovery strategies deterministically using a single reference timestamp.
     *
     * @return array<string, mixed>
     */
    public function compareAll(User $user, int $days = 7, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $assessment = $this->assessmentService->assess($user, $days, $now);

        $strategies = [];
        foreach (RecoveryPlan::STRATEGIES as $strategy) {
            $strategies[$strategy] = $this->previewStrategy($user, $strategy, $days, $now, $assessment);
        }

        return [
            'assessment' => $assessment,
            'recommended_strategy' => $assessment['recommended_strategy'],
            'strategies' => $strategies,
        ];
    }

    /**
     * Apply a student-approved recovery plan safely inside a DB transaction with stale-plan 409 check,
     * idempotency protection, locked-block preservation, and hard-constraint validation on any edits.
     *
     * @param  array<int, array<string, mixed>>|null  $editedBlocks
     * @return array{recovery_plan: RecoveryPlan, blocks: array<int, array<string, mixed>>, already_accepted: bool}
     */
    public function accept(
        User $user,
        string $strategy,
        int $days,
        string $expectedFingerprint,
        ?string $idempotencyKey = null,
        ?array $editedBlocks = null,
        ?string $reason = null,
        ?CarbonImmutable $now = null,
    ): array {
        $now ??= CarbonImmutable::now();

        // Duplicate acceptance guard via idempotency_key or active matching fingerprint
        if ($idempotencyKey) {
            $existingByKey = $user->recoveryPlans()
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existingByKey) {
                $blocks = $existingByKey->blocks()
                    ->with(['subject:id,name,code,color', 'task:id,title', 'reviewer:id,topic'])
                    ->orderBy('scheduled_start')
                    ->get();

                return [
                    'recovery_plan' => $existingByKey,
                    'blocks' => $blocks->map(fn (StudyBlock $b) => $this->scheduler->formatBlock($b))->all(),
                    'already_accepted' => true,
                ];
            }
        }

        $assessment = $this->assessmentService->assess($user, $days, $now);
        $preview = $this->previewStrategy($user, $strategy, $days, $now, $assessment);

        if ($preview['schedule_fingerprint'] !== $expectedFingerprint) {
            abort(409, 'Your schedule, tasks, or availability changed since this recovery preview was generated. Refresh the preview before applying.');
        }

        $blocksToApply = $preview['proposed_blocks'];
        if ($editedBlocks !== null && $editedBlocks !== []) {
            $blocksToApply = $this->validateEditedBlocks($user, $preview, $editedBlocks, $now);
        }

        return DB::transaction(function () use ($user, $assessment, $preview, $blocksToApply, $strategy, $idempotencyKey, $reason, $now): array {
            // 1. Mark replaced unlocked future blocks & actionable missed/partial blocks as 'rescheduled'
            // Locked, manual, and completed blocks are NEVER modified.
            if (! empty($preview['replaced_block_ids'])) {
                $user->studyBlocks()
                    ->whereIn('id', $preview['replaced_block_ids'])
                    ->where('is_locked', false)
                    ->where('block_type', '!=', 'manual')
                    ->where('status', 'scheduled')
                    ->update(['status' => 'rescheduled']);
            }

            if (! empty($preview['missed_block_ids'])) {
                $user->studyBlocks()
                    ->whereIn('id', $preview['missed_block_ids'])
                    ->whereIn('status', ['scheduled', 'missed'])
                    ->update(['status' => 'rescheduled']);
            }

            // 2. Supersede overlapping active study plans and create the new active plan
            $user->studyPlans()
                ->where('status', 'active')
                ->where('period_start', '<=', $preview['period_end'])
                ->where('period_end', '>=', $preview['period_start'])
                ->update(['status' => 'superseded']);

            $studyPlan = $user->studyPlans()->create([
                'period_start' => $preview['period_start'],
                'period_end' => $preview['period_end'],
                'status' => 'active',
                'generated_at' => $now,
                'algorithm_version' => self::ALGORITHM_VERSION,
                'fingerprint' => $preview['schedule_fingerprint'],
                'metadata' => [
                    'strategy' => $strategy,
                    'allocated_minutes' => $preview['metrics']['planned_new_minutes'],
                    'unallocated_workload_minutes' => $preview['metrics']['unallocated_minutes'],
                ],
            ]);

            // 3. Supersede prior accepted recovery plans covering the same period? Keep prior history as 'accepted' for audit trail!
            $recoveryPlan = $user->recoveryPlans()->create([
                'study_plan_id' => $studyPlan->id,
                'strategy' => $strategy,
                'status' => 'accepted',
                'period_start' => $preview['period_start'],
                'period_end' => $preview['period_end'],
                'schedule_fingerprint' => $preview['schedule_fingerprint'],
                'idempotency_key' => $idempotencyKey,
                'recovery_reason' => $reason ?: $assessment['explanation'],
                'assessment_snapshot' => $assessment['summary'],
                'original_schedule_snapshot' => [
                    'missed_blocks' => $preview['missed_blocks'],
                    'replaced_blocks' => $preview['replaced_blocks'],
                    'preserved_blocks' => $preview['preserved_blocks'],
                ],
                'proposed_schedule_snapshot' => $blocksToApply,
                'changes_summary' => [
                    'moved_count' => count($preview['replaced_blocks']) + count($preview['missed_blocks']),
                    'created_count' => count($blocksToApply),
                    'preserved_locked_count' => count($preview['preserved_blocks']),
                    'unallocated_minutes' => $preview['metrics']['unallocated_minutes'],
                    'planned_minutes' => array_sum(array_column($blocksToApply, 'planned_minutes')),
                ],
                'decided_at' => $now,
            ]);

            // 4. Create the approved study blocks linked to both study_plan_id and recovery_plan_id
            $created = [];
            foreach ($blocksToApply as $pb) {
                $block = $user->studyBlocks()->create([
                    'study_plan_id' => $studyPlan->id,
                    'recovery_plan_id' => $recoveryPlan->id,
                    'rescheduled_from_block_id' => $pb['rescheduled_from_block_id'] ?? null,
                    'subject_id' => $pb['subject_id'],
                    'task_id' => $pb['task_id'],
                    'reviewer_id' => $pb['reviewer_id'] ?? null,
                    'scheduled_start' => $pb['scheduled_start'],
                    'scheduled_end' => $pb['scheduled_end'],
                    'planned_minutes' => $pb['planned_minutes'],
                    'block_type' => $pb['block_type'] === 'review' ? 'review' : 'recovery',
                    'status' => 'scheduled',
                    'is_locked' => false,
                    'reason' => $pb['reason'],
                ]);
                $block->load(['subject:id,name,code,color', 'task:id,title', 'reviewer:id,topic']);
                $created[] = $this->scheduler->formatBlock($block);
            }

            return [
                'recovery_plan' => $recoveryPlan,
                'blocks' => $created,
                'already_accepted' => false,
            ];
        });
    }

    /**
     * Record a student's decision to reject a proposed recovery plan without touching their schedule.
     */
    public function reject(
        User $user,
        string $strategy,
        int $days,
        string $fingerprint,
        ?string $reason = null,
        ?CarbonImmutable $now = null,
    ): RecoveryPlan {
        $now ??= CarbonImmutable::now();
        $assessment = $this->assessmentService->assess($user, $days, $now);
        $preview = $this->previewStrategy($user, $strategy, $days, $now, $assessment);

        return $user->recoveryPlans()->create([
            'study_plan_id' => null,
            'strategy' => $strategy,
            'status' => 'rejected',
            'period_start' => $preview['period_start'],
            'period_end' => $preview['period_end'],
            'schedule_fingerprint' => $fingerprint,
            'recovery_reason' => $reason ?: 'Student chose to keep the existing schedule.',
            'assessment_snapshot' => $assessment['summary'],
            'original_schedule_snapshot' => [
                'missed_blocks' => $preview['missed_blocks'],
            ],
            'proposed_schedule_snapshot' => $preview['proposed_blocks'],
            'changes_summary' => [
                'moved_count' => 0,
                'created_count' => 0,
                'preserved_locked_count' => count($preview['preserved_blocks']),
                'unallocated_minutes' => $preview['metrics']['unallocated_minutes'],
            ],
            'decided_at' => $now,
        ]);
    }

    /**
     * Build recovery history and non-judgmental outcome indicators from live linked blocks.
     *
     * @return array<string, mixed>
     */
    public function historyAndOutcomes(User $user, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        $plans = $user->recoveryPlans()
            ->with(['blocks' => fn ($q) => $q->with(['subject:id,name,code,color', 'task:id,title,status,due_date'])->orderBy('scheduled_start')])
            ->orderByDesc('decided_at')
            ->take(20)
            ->get();

        $acceptedCount = 0;
        $rejectedCount = 0;
        $blocksCompleted = 0;
        $blocksPending = 0;
        $blocksRepeatedMissed = 0;
        $rescheduledMinutes = 0;
        $recoveredTaskIds = [];

        $graceCutoff = $now->subMinutes(MissedBlockDetectionService::GRACE_MINUTES);

        $items = $plans->map(function (RecoveryPlan $p) use (
            &$acceptedCount,
            &$rejectedCount,
            &$blocksCompleted,
            &$blocksPending,
            &$blocksRepeatedMissed,
            &$rescheduledMinutes,
            &$recoveredTaskIds,
            $graceCutoff,
        ): array {
            if ($p->status === 'accepted') {
                $acceptedCount++;
                $rescheduledMinutes += (int) ($p->changes_summary['planned_minutes'] ?? 0);
            } elseif ($p->status === 'rejected') {
                $rejectedCount++;
            }

            $planCompleted = 0;
            $planPending = 0;
            $planMissed = 0;

            foreach ($p->blocks as $b) {
                if ($b->status === 'completed') {
                    $planCompleted++;
                    $blocksCompleted++;
                    if ($b->task && $b->task->status === 'Completed') {
                        $recoveredTaskIds[$b->task->id] = true;
                    }
                } elseif ($b->status === 'missed' || ($b->status === 'scheduled' && $b->scheduled_end && CarbonImmutable::instance($b->scheduled_end)->lte($graceCutoff))) {
                    $planMissed++;
                    $blocksRepeatedMissed++;
                } elseif ($b->status === 'scheduled') {
                    $planPending++;
                    $blocksPending++;
                }
            }

            return [
                'id' => $p->id,
                'strategy' => $p->strategy,
                'strategy_label' => self::STRATEGY_META[$p->strategy]['label'] ?? ucfirst($p->strategy),
                'status' => $p->status,
                'period_start' => $p->period_start?->toDateString(),
                'period_end' => $p->period_end?->toDateString(),
                'recovery_reason' => $p->recovery_reason,
                'decided_at' => $p->decided_at?->toIso8601String(),
                'changes_summary' => $p->changes_summary ?? [],
                'outcomes' => [
                    'total_blocks' => $p->blocks->count(),
                    'completed_blocks' => $planCompleted,
                    'pending_blocks' => $planPending,
                    'missed_again_blocks' => $planMissed,
                ],
            ];
        })->values()->all();

        return [
            'outcomes' => [
                'plans_accepted' => $acceptedCount,
                'plans_rejected' => $rejectedCount,
                'recovery_blocks_completed' => $blocksCompleted,
                'recovery_blocks_pending' => $blocksPending,
                'repeated_missed_blocks' => $blocksRepeatedMissed,
                'workload_rescheduled_minutes' => $rescheduledMinutes,
                'deadlines_recovered' => count($recoveredTaskIds),
            ],
            'history' => $items,
        ];
    }

    /**
     * Build strategy-specific options passed into AdaptiveSchedulerService::preview().
     *
     * @param  array<string, mixed>  $assessment
     * @param  array<int, int>  $missedBlockByTask
     * @param  array<int, int>  $gapSubjectBoosts
     * @return array<string, mixed>
     */
    private function buildStrategyOptions(
        string $strategy,
        StudyPreference $prefs,
        array $assessment,
        array $missedBlockByTask,
        array $gapSubjectBoosts,
    ): array {
        $base = [
            'strategy' => $strategy,
            'use_remaining_workload_service' => true,
            'recovery_task_ids' => array_keys($missedBlockByTask),
        ];

        return match ($strategy) {
            'deadline_first' => [
                ...$base,
                'ordering' => 'deadline_first',
                'preferred_block_minutes' => min($prefs->max_block_minutes, max($prefs->preferred_block_minutes, 60)),
                'break_minutes' => $prefs->break_minutes,
                'daily_cap_minutes' => $prefs->max_daily_study_minutes,
                'spread_daily_soft_cap' => false,
                'max_subjects_per_day' => null,
            ],
            'light' => [
                ...$base,
                'ordering' => 'standard',
                'preferred_block_minutes' => max($prefs->min_block_minutes, min($prefs->preferred_block_minutes, 35)),
                'break_minutes' => $prefs->break_minutes + 5,
                'daily_cap_minutes' => max($prefs->min_block_minutes, (int) round($prefs->max_daily_study_minutes * 0.65)),
                'spread_daily_soft_cap' => true,
                'max_subjects_per_day' => null,
            ],
            'focused' => [
                ...$base,
                'ordering' => 'focused',
                'preferred_block_minutes' => min($prefs->max_block_minutes, $prefs->preferred_block_minutes + 15),
                'break_minutes' => $prefs->break_minutes,
                'daily_cap_minutes' => $prefs->max_daily_study_minutes,
                'spread_daily_soft_cap' => false,
                'max_subjects_per_day' => 2,
                'topic_gap_subject_boosts' => $gapSubjectBoosts,
            ],
            default => [ // balanced
                ...$base,
                'ordering' => 'standard',
                'preferred_block_minutes' => $prefs->preferred_block_minutes,
                'break_minutes' => $prefs->break_minutes,
                'daily_cap_minutes' => $prefs->max_daily_study_minutes,
                'spread_daily_soft_cap' => true,
                'max_subjects_per_day' => null,
            ],
        };
    }

    /**
     * Validate student-edited proposed blocks strictly against hard constraints before acceptance.
     *
     * @param  array<string, mixed>  $preview
     * @param  array<int, array<string, mixed>>  $editedBlocks
     * @return array<int, array<string, mixed>>
     */
    private function validateEditedBlocks(User $user, array $preview, array $editedBlocks, CarbonImmutable $now): array
    {
        $prefs = $this->availabilityService->preferencesFor($user);
        $start = CarbonImmutable::parse($preview['period_start'])->startOfDay();
        $end = CarbonImmutable::parse($preview['period_end'])->startOfDay();
        $windows = $this->availabilityService->windowsForPeriod($user, $start, $end, true, $now);

        $preservedIntervalsByDate = [];
        $dailyTotals = [];
        foreach ($preview['preserved_blocks'] as $pb) {
            $d = $pb['date'];
            $s = CarbonImmutable::parse($pb['scheduled_start']);
            $e = CarbonImmutable::parse($pb['scheduled_end']);
            $preservedIntervalsByDate[$d][] = [$s->hour * 60 + $s->minute, $e->hour * 60 + $e->minute];
            $dailyTotals[$d] = ($dailyTotals[$d] ?? 0) + (int) $pb['planned_minutes'];
        }

        $validated = [];
        $acceptedIntervalsByDate = $preservedIntervalsByDate;

        foreach ($editedBlocks as $idx => $eb) {
            $blockStart = CarbonImmutable::parse((string) ($eb['scheduled_start'] ?? ''));
            $mins = (int) ($eb['planned_minutes'] ?? 0);
            if ($mins < 10 || $mins > $prefs->max_block_minutes) {
                throw ValidationException::withMessages([
                    "edited_blocks.{$idx}.planned_minutes" => "Block duration must be between 10 and {$prefs->max_block_minutes} minutes.",
                ]);
            }

            $dateStr = $blockStart->toDateString();
            if (! isset($windows[$dateStr])) {
                throw ValidationException::withMessages([
                    "edited_blocks.{$idx}.scheduled_start" => 'Edited block falls outside the recovery planning period.',
                ]);
            }

            $sMin = $blockStart->hour * 60 + $blockStart->minute;
            $eMin = $sMin + $mins;

            // Check availability window containment
            $fitsWindow = false;
            foreach ($windows[$dateStr] as [$ws, $we]) {
                if ($sMin >= $ws && $eMin <= $we) {
                    $fitsWindow = true;
                    break;
                }
            }
            if (! $fitsWindow) {
                throw ValidationException::withMessages([
                    "edited_blocks.{$idx}.scheduled_start" => "Edited block on {$dateStr} falls outside your configured study availability.",
                ]);
            }

            // Check overlap against preserved locked/manual blocks and other edited blocks
            foreach ($acceptedIntervalsByDate[$dateStr] ?? [] as [$os, $oe]) {
                if ($sMin < $oe && $eMin > $os) {
                    throw ValidationException::withMessages([
                        "edited_blocks.{$idx}.scheduled_start" => "Edited block on {$dateStr} overlaps another scheduled or locked study block.",
                    ]);
                }
            }

            $dailyTotals[$dateStr] = ($dailyTotals[$dateStr] ?? 0) + $mins;
            if ($dailyTotals[$dateStr] > $prefs->max_daily_study_minutes) {
                throw ValidationException::withMessages([
                    "edited_blocks.{$idx}.planned_minutes" => "Daily limit ({$prefs->max_daily_study_minutes}m) exceeded on {$dateStr}.",
                ]);
            }

            // Verify ownership of subject & non-completed task
            $subjectId = (int) ($eb['subject_id'] ?? 0);
            $ownsSubject = $user->subjects()->active()->whereKey($subjectId)->exists();
            if (! $ownsSubject) {
                throw ValidationException::withMessages([
                    "edited_blocks.{$idx}.subject_id" => 'Selected subject must be one of your active subjects.',
                ]);
            }

            $taskId = ! empty($eb['task_id']) ? (int) $eb['task_id'] : null;
            if ($taskId !== null) {
                $task = Task::query()->where('user_id', $user->id)->where('subject_id', $subjectId)->find($taskId);
                if (! $task || $task->status === 'Completed' || (int) $task->progress >= 100) {
                    throw ValidationException::withMessages([
                        "edited_blocks.{$idx}.task_id" => 'Completed or invalid tasks cannot be scheduled in a recovery plan.',
                    ]);
                }
            }

            $acceptedIntervalsByDate[$dateStr][] = [$sMin, $eMin];
            $blockEnd = $blockStart->addMinutes($mins);

            $validated[] = [
                'subject_id' => $subjectId,
                'task_id' => $taskId,
                'reviewer_id' => ! empty($eb['reviewer_id']) ? (int) $eb['reviewer_id'] : null,
                'rescheduled_from_block_id' => ! empty($eb['rescheduled_from_block_id']) ? (int) $eb['rescheduled_from_block_id'] : null,
                'scheduled_start' => $blockStart->format('Y-m-d H:i:s'),
                'scheduled_end' => $blockEnd->format('Y-m-d H:i:s'),
                'date' => $dateStr,
                'planned_minutes' => $mins,
                'block_type' => ($eb['block_type'] ?? 'recovery') === 'review' ? 'review' : 'recovery',
                'reason' => (string) ($eb['reason'] ?? 'Adjusted by student during recovery review.'),
            ];
        }

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $assessment
     * @param  array<int, array<string, mixed>>  $proposedBlocks
     * @param  array<int, array<string, mixed>>  $preservedBlocks
     * @param  array<int, array<string, mixed>>  $replacedBlocks
     * @param  array<int, array<string, mixed>>  $unallocatedTasks
     * @param  array<int, array<string, mixed>>  $dailyList
     * @return array<string, string>
     */
    private function buildPlanExplanations(
        string $strategy,
        array $assessment,
        array $proposedBlocks,
        array $preservedBlocks,
        array $replacedBlocks,
        array $unallocatedTasks,
        array $dailyList,
        bool $feasible,
    ): array {
        $missedCount = count($assessment['missed_blocks']);
        $replacedCount = count($replacedBlocks);
        $lockedCount = count($preservedBlocks);
        $proposedCount = count($proposedBlocks);
        $activeDays = collect($dailyList)->filter(fn ($d) => $d['proposed_new_minutes'] > 0)->pluck('date')->all();

        $topTaskTitles = collect($proposedBlocks)
            ->pluck('task_title')
            ->filter()
            ->unique()
            ->take(3)
            ->values()
            ->all();

        $movedSummary = $missedCount > 0 || $replacedCount > 0
            ? "Replaces {$missedCount} missed/partial block(s) and {$replacedCount} unlocked future block(s) with {$proposedCount} fresh study block(s), while keeping all {$lockedCount} locked or manual block(s) untouched."
            : "Creates {$proposedCount} study block(s) across your open availability while preserving {$lockedCount} locked or manual block(s).";

        $prioritizedSummary = $topTaskTitles !== []
            ? 'Prioritized first: '.implode(', ', $topTaskTitles).'.'
            : 'No unfinished tasks with time estimates required scheduling.';

        $daySummary = $activeDays !== []
            ? match ($strategy) {
                'balanced' => 'Distributed smoothly across '.count($activeDays).' available day(s) to avoid heavy cramming on a single evening.',
                'deadline_first' => 'Front-loaded into your earliest available windows ('.implode(', ', array_slice($activeDays, 0, 3)).') ahead of approaching deadlines.',
                'light' => 'Scheduled shorter blocks with extra break cushions across '.count($activeDays).' day(s) under a gentler daily limit.',
                'focused' => 'Grouped into deeper focus sessions across '.count($activeDays).' day(s), limiting daily subject switching.',
                default => 'Scheduled across '.count($activeDays).' available day(s).',
            }
        : 'No available open study windows were found in this period.';

        $manageabilitySummary = $feasible
            ? 'All estimated remaining work fits within your configured availability and daily limits.'
            : ((int) $assessment['summary']['usable_capacity_minutes'] === 0
                ? 'Recovery cannot schedule blocks yet because no open study availability is configured for this period.'
                : count($unallocatedTasks).' task(s) still have remaining work that does not fit before their deadlines under this strategy.');

        $atRiskSummary = $unallocatedTasks !== []
            ? implode('; ', array_map(fn ($u) => "{$u['title']} ({$u['unallocated_minutes']}m remaining)", array_slice($unallocatedTasks, 0, 3)))
            : 'No remaining deadline shortfalls under this proposal.';

        $limitations = $unallocatedTasks !== []
            ? ($strategy === 'light'
                ? 'Light Recovery intentionally caps daily study time to prevent burnout. Switch to Deadline-First or add temporary availability in Settings to cover the shortfall.'
                : 'Your configured availability windows and daily study limit cannot absorb all remaining hours before every deadline. Consider adding a temporary availability exception or adjusting priorities.')
            : 'All hard constraints (availability windows, locked blocks, break cushions, and daily study limits) are fully satisfied.';

        return [
            'moved_summary' => $movedSummary,
            'prioritized_summary' => $prioritizedSummary,
            'day_selection_summary' => $daySummary,
            'manageability_summary' => $manageabilitySummary,
            'at_risk_summary' => $atRiskSummary,
            'limitations' => $limitations,
        ];
    }
}
