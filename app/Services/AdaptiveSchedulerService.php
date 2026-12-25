<?php

namespace App\Services;

use App\Models\StudyBlock;
use App\Models\StudyPlan;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class AdaptiveSchedulerService
{
    public const ALGORITHM_VERSION = 'greedy-v1';

    public function __construct(
        private readonly AvailabilityService $availabilityService,
        private readonly WorkloadForecastService $forecastService,
        private readonly StudyLoadService $studyLoadService,
        private readonly ReviewQueueService $reviewQueueService,
        private readonly ?RemainingWorkloadService $remainingWorkloadService = null,
    ) {}

    /**
     * Load shared read-only scheduling inputs once so multi-strategy comparisons reuse them in memory.
     *
     * @return array<string, mixed>
     */
    public function loadPreviewSnapshot(
        User $user,
        CarbonImmutable $start,
        int $days,
        CarbonImmutable $now,
        bool $useRemainingService = true,
    ): array {
        $start = $start->startOfDay();
        $end = $start->addDays(max(1, min(14, $days)) - 1)->startOfDay();

        return [
            'windows' => $this->availabilityService->windowsForPeriod($user, $start, $end, true, $now),
            'forecast' => $this->forecastService->forecastForPeriod($user, $start, $days, $now),
            'existing_blocks' => $user->studyBlocks()
                ->with(['subject:id,name,code,color', 'task:id,title', 'reviewer:id,topic'])
                ->where('status', 'scheduled')
                ->whereBetween('scheduled_start', [$start->startOfDay(), $end->endOfDay()])
                ->whereHas('subject', fn ($q) => $q->whereNull('archived_at'))
                ->orderBy('scheduled_start')
                ->get(),
            'active_tasks' => $user->tasks()
                ->with($useRemainingService ? ['subject', 'subtasks', 'studySessions'] : ['subject'])
                ->where('status', '!=', 'Completed')
                ->whereHas('subject', fn ($q) => $q->whereNull('archived_at'))
                ->get(),
            'review_queue' => $this->reviewQueueService->build($user, null, null, null, 'scheduled', $now),
        ];
    }

    /**
     * Generate a non-destructive proposed schedule preview.
     * Supports optional strategy overrides (Phase 12C) while preserving exact greedy-v1 defaults.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function preview(
        User $user,
        ?CarbonImmutable $startDate = null,
        int $days = 7,
        bool $replaceUnlocked = true,
        ?CarbonImmutable $now = null,
        array $options = [],
    ): array {
        $now ??= CarbonImmutable::now();
        $days = max(1, min(14, $days));
        $start = ($startDate ?? $now)->startOfDay();
        $end = $start->addDays($days - 1)->startOfDay();

        $prefs = $this->availabilityService->preferencesFor($user);
        $preferredBlockMin = isset($options['preferred_block_minutes'])
            ? max($prefs->min_block_minutes, min($prefs->max_block_minutes, (int) $options['preferred_block_minutes']))
            : $prefs->preferred_block_minutes;
        $breakMinutes = isset($options['break_minutes'])
            ? max($prefs->break_minutes, (int) $options['break_minutes'])
            : $prefs->break_minutes;
        $dailyHardCap = isset($options['daily_cap_minutes'])
            ? max($prefs->min_block_minutes, min($prefs->max_daily_study_minutes, (int) $options['daily_cap_minutes']))
            : $prefs->max_daily_study_minutes;
        $ordering = (string) ($options['ordering'] ?? 'standard');
        $spreadDailySoftCap = (bool) ($options['spread_daily_soft_cap'] ?? false);
        $maxSubjectsPerDay = isset($options['max_subjects_per_day']) ? (int) $options['max_subjects_per_day'] : null;
        $topicGapBoosts = is_array($options['topic_gap_subject_boosts'] ?? null) ? $options['topic_gap_subject_boosts'] : [];
        $useRemainingService = (bool) ($options['use_remaining_workload_service'] ?? false);
        $recoveryTaskIds = array_flip(array_map('intval', $options['recovery_task_ids'] ?? []));

        $snapshot = is_array($options['snapshot'] ?? null) ? $options['snapshot'] : null;
        $windows = $snapshot['windows'] ?? $this->availabilityService->windowsForPeriod($user, $start, $end, true, $now);
        $forecast = $snapshot['forecast'] ?? $this->forecastService->forecastForPeriod($user, $start, $days, $now);

        // Existing scheduled blocks within the horizon
        $existingBlocks = $snapshot['existing_blocks'] ?? $user->studyBlocks()
            ->with(['subject:id,name,code,color', 'task:id,title', 'reviewer:id,topic'])
            ->where('status', 'scheduled')
            ->whereBetween('scheduled_start', [$start->startOfDay(), $end->endOfDay()])
            ->whereHas('subject', fn ($q) => $q->whereNull('archived_at'))
            ->orderBy('scheduled_start')
            ->get();

        // Locked, manual, or preserved (if !replaceUnlocked) blocks occupy time windows
        $preservedBlocks = $existingBlocks->filter(function (StudyBlock $b) use ($replaceUnlocked): bool {
            return $b->is_locked || $b->block_type === 'manual' || ! $replaceUnlocked;
        })->values();

        $replacedBlockModels = $existingBlocks
            ->reject(fn (StudyBlock $b) => $preservedBlocks->contains('id', $b->id))
            ->values();
        $replacedBlockIds = $replacedBlockModels->pluck('id')->all();

        // Build mutable free intervals and daily allocated tracker from preserved blocks
        $freeByDate = $windows;
        $dailyUsed = [];
        $dailySubjects = [];
        $alreadyAllocatedByTask = [];

        foreach (array_keys($freeByDate) as $dateStr) {
            $dailyUsed[$dateStr] = 0;
            $dailySubjects[$dateStr] = [];
        }

        foreach ($preservedBlocks as $block) {
            $dateStr = $block->scheduled_start->toDateString();
            if (! isset($freeByDate[$dateStr])) {
                continue;
            }
            $sMin = $block->scheduled_start->hour * 60 + $block->scheduled_start->minute;
            $eMin = $block->scheduled_end->hour * 60 + $block->scheduled_end->minute;
            // Reserve break cushion around preserved blocks
            $freeByDate[$dateStr] = $this->availabilityService->subtractInterval(
                $freeByDate[$dateStr],
                [max(0, $sMin - $breakMinutes), min(1440, $eMin + $breakMinutes)]
            );
            $dailyUsed[$dateStr] += (int) $block->planned_minutes;
            $dailySubjects[$dateStr][$block->subject_id] = true;
            if ($block->task_id) {
                $alreadyAllocatedByTask[$block->task_id] = ($alreadyAllocatedByTask[$block->task_id] ?? 0) + (int) $block->planned_minutes;
            }
        }

        // Eligible active tasks from non-archived subjects
        $activeTasks = $snapshot['active_tasks'] ?? $user->tasks()
            ->with($useRemainingService ? ['subject', 'subtasks', 'studySessions'] : ['subject'])
            ->where('status', '!=', 'Completed')
            ->whereHas('subject', fn ($q) => $q->whereNull('archived_at'))
            ->get();

        $missingEstimates = [];
        $candidates = [];
        $priorityWeight = ['High' => 3, 'Medium' => 2, 'Low' => 1];
        $remService = $useRemainingService ? ($this->remainingWorkloadService ?? app(RemainingWorkloadService::class)) : null;

        foreach ($activeTasks as $task) {
            $rem = $remService
                ? $remService->evaluateTask($task)['remaining_minutes']
                : $this->forecastService->remainingMinutes($task);
            if ($rem === null) {
                $missingEstimates[] = [
                    'task_id' => $task->id,
                    'title' => $task->title,
                    'subject_code' => $task->subject?->code,
                    'due_date' => $task->due_date?->toDateString(),
                ];

                continue;
            }

            $netRem = max(0, $rem - ($alreadyAllocatedByTask[$task->id] ?? 0));
            if ($netRem <= 0) {
                continue;
            }

            $scored = $this->studyLoadService->scoreTask($task);
            $dueStr = $task->due_date?->toDateString();
            $isOverdue = $dueStr !== null && $dueStr < $now->toDateString();
            $focusScore = $scored['priority_score']
                + ($topicGapBoosts[$task->subject_id] ?? 0)
                + (in_array($task->task_type, ['Exam', 'Project'], true) ? 15 : 0)
                + (isset($recoveryTaskIds[$task->id]) ? 10 : 0);

            $candidates[] = [
                'task' => $task,
                'due_date' => $dueStr,
                'is_overdue' => $isOverdue,
                'is_recovery_task' => isset($recoveryTaskIds[$task->id]),
                'remaining_minutes' => $netRem,
                'priority_score' => $scored['priority_score'],
                'focus_score' => $focusScore,
                'priority_weight' => $priorityWeight[$task->priority] ?? 0,
            ];
        }

        // Deterministic ordering per selected profile (default preserves exact greedy-v1 order)
        usort($candidates, function (array $a, array $b) use ($now, $ordering): int {
            if ($ordering === 'deadline_first') {
                if ($a['is_overdue'] !== $b['is_overdue']) {
                    return $a['is_overdue'] ? -1 : 1;
                }

                return strcmp($a['due_date'] ?? '9999-99-99', $b['due_date'] ?? '9999-99-99')
                    ?: ($b['priority_score'] <=> $a['priority_score'])
                    ?: ($b['remaining_minutes'] <=> $a['remaining_minutes'])
                    ?: ($a['task']->id <=> $b['task']->id);
            }

            if ($ordering === 'focused') {
                if ($a['is_overdue'] !== $b['is_overdue']) {
                    return $a['is_overdue'] ? -1 : 1;
                }

                return ($b['focus_score'] <=> $a['focus_score'])
                    ?: strcmp($a['due_date'] ?? '9999-99-99', $b['due_date'] ?? '9999-99-99')
                    ?: ($b['remaining_minutes'] <=> $a['remaining_minutes'])
                    ?: ($a['task']->id <=> $b['task']->id);
            }

            if ($a['is_overdue'] !== $b['is_overdue']) {
                return $a['is_overdue'] ? -1 : 1;
            }
            $aUrgent = $a['due_date'] !== null && $a['due_date'] <= $now->addDays(2)->toDateString();
            $bUrgent = $b['due_date'] !== null && $b['due_date'] <= $now->addDays(2)->toDateString();
            if ($aUrgent !== $bUrgent) {
                return $aUrgent ? -1 : 1;
            }

            return ($b['priority_score'] <=> $a['priority_score'])
                ?: strcmp($a['due_date'] ?? '9999-99-99', $b['due_date'] ?? '9999-99-99')
                ?: ($b['remaining_minutes'] <=> $a['remaining_minutes'])
                ?: ($b['priority_weight'] <=> $a['priority_weight'])
                ?: ($a['task']->id <=> $b['task']->id);
        });

        // For Balanced / Light strategies, compute a soft daily spread target so work distributes smoothly across open days
        $openDaysCount = count(array_filter($freeByDate, fn ($ivs) => $this->availabilityService->totalMinutes($ivs) >= $prefs->min_block_minutes));
        $totalCandidateMinutes = array_sum(array_column($candidates, 'remaining_minutes'));
        $softSpreadCap = ($spreadDailySoftCap && $openDaysCount > 0)
            ? max($preferredBlockMin, min($dailyHardCap, (int) ceil(($totalCandidateMinutes / $openDaysCount) * 1.15)))
            : $dailyHardCap;

        $proposedBlocks = [];
        $unallocatedTasks = [];
        $allocatedTotal = 0;

        foreach ($candidates as $cand) {
            /** @var Task $task */
            $task = $cand['task'];
            $rem = $cand['remaining_minutes'];
            $dueStr = $cand['due_date'];
            $isOverdue = $cand['is_overdue'];
            $isRecoveryTask = (bool) ($cand['is_recovery_task'] ?? false);
            $partsCreated = 0;

            // Two passes when soft spread cap or subject-switching cap is active:
            // Pass 0 enforces soft preference; Pass 1 falls back to hard cap before leaving work unallocated
            $passes = ($softSpreadCap < $dailyHardCap || $maxSubjectsPerDay !== null) ? [0, 1] : [1];

            foreach ($passes as $pass) {
                if ($rem <= 0) {
                    break;
                }
                $effectiveDailyCap = $pass === 0 ? $softSpreadCap : $dailyHardCap;
                $enforceSubjectCap = $pass === 0 && $maxSubjectsPerDay !== null;

                foreach (array_keys($freeByDate) as $dateStr) {
                    if ($rem <= 0) {
                        break;
                    }
                    // Respect deadline cutoff for non-overdue tasks
                    if (! $isOverdue && $dueStr !== null && $dateStr > $dueStr) {
                        break;
                    }

                    if (
                        $enforceSubjectCap
                        && ! isset($dailySubjects[$dateStr][$task->subject_id])
                        && count($dailySubjects[$dateStr]) >= $maxSubjectsPerDay
                    ) {
                        continue;
                    }

                    $dailyRemainingCap = $effectiveDailyCap - $dailyUsed[$dateStr];
                    if ($dailyRemainingCap < $prefs->min_block_minutes) {
                        continue;
                    }

                    $nextIntervals = [];
                    foreach ($freeByDate[$dateStr] as [$s, $e]) {
                        $cursor = $s;
                        while ($rem > 0 && $dailyRemainingCap >= $prefs->min_block_minutes && ($e - $cursor) >= $prefs->min_block_minutes) {
                            $slot = min($e - $cursor, $dailyRemainingCap, $prefs->max_block_minutes);
                            $want = $rem <= $preferredBlockMin ? $rem : min($preferredBlockMin, $rem);
                            if ($rem <= $prefs->max_block_minutes && $rem > $preferredBlockMin && $ordering !== 'light' && ! $spreadDailySoftCap) {
                                $want = $rem;
                            }
                            $alloc = min($slot, $want);

                            // Avoid tiny trailing scraps smaller than min_block_minutes unless it's the final remaining minutes of the task
                            if ($alloc < $prefs->min_block_minutes && $rem >= $prefs->min_block_minutes) {
                                break;
                            }
                            $alloc = max(1, (int) $alloc);

                            $blockStart = CarbonImmutable::parse("{$dateStr} 00:00:00")->addMinutes($cursor);
                            $blockEnd = $blockStart->addMinutes($alloc);
                            $partsCreated++;

                            $reason = $isOverdue
                                ? "Overdue recovery block for \"{$task->title}\" (due {$dueStr})."
                                : ($isRecoveryTask
                                    ? "Recovery block for \"{$task->title}\" ahead of {$dueStr}."
                                    : ($partsCreated > 1
                                        ? "Split across multiple blocks to stay within your {$preferredBlockMin}m preferred duration before {$dueStr}."
                                        : "Scheduled before {$dueStr} (priority score {$cand['priority_score']} pts)."));

                            $proposedBlocks[] = [
                                'subject_id' => $task->subject_id,
                                'subject' => $task->subject ? [
                                    'id' => $task->subject->id,
                                    'name' => $task->subject->name,
                                    'code' => $task->subject->code,
                                    'color' => $task->subject->color,
                                ] : null,
                                'task_id' => $task->id,
                                'task_title' => $task->title,
                                'reviewer_id' => null,
                                'scheduled_start' => $blockStart->format('Y-m-d H:i:s'),
                                'scheduled_end' => $blockEnd->format('Y-m-d H:i:s'),
                                'date' => $dateStr,
                                'planned_minutes' => $alloc,
                                'block_type' => ($isOverdue || $isRecoveryTask) ? 'recovery' : 'task',
                                'status' => 'proposed',
                                'is_locked' => false,
                                'reason' => $reason,
                            ];

                            $rem -= $alloc;
                            $dailyUsed[$dateStr] += $alloc;
                            $dailySubjects[$dateStr][$task->subject_id] = true;
                            $dailyRemainingCap -= $alloc;
                            $allocatedTotal += $alloc;

                            // Reserve break gap after allocated block
                            $cursor += $alloc + $breakMinutes;
                        }

                        if ($cursor < $e) {
                            $nextIntervals[] = [$cursor, $e];
                        }
                    }
                    $freeByDate[$dateStr] = $nextIntervals;
                }
            }

            if ($rem > 0) {
                $unallocatedTasks[] = [
                    'task_id' => $task->id,
                    'title' => $task->title,
                    'subject_code' => $task->subject?->code,
                    'due_date' => $dueStr,
                    'is_overdue' => $isOverdue,
                    'unallocated_minutes' => $rem,
                    'reason' => $isOverdue
                        ? "Not enough open capacity across {$start->toDateString()}–{$end->toDateString()} to fit {$rem}m of overdue recovery work."
                        : "Insufficient available study time before {$dueStr} to allocate remaining {$rem}m.",
                ];
            }
        }

        // Schedule independent due flashcard review blocks only in remaining open capacity (never displacing tasks)
        $reviewQueue = $snapshot['review_queue'] ?? $this->reviewQueueService->build($user, null, null, null, 'scheduled', $now);
        $dueCardsBySubject = collect($reviewQueue['cards'])
            ->filter(fn (array $c) => ($c['deck']['subject']['id'] ?? null) !== null && $c['state'] !== 'new')
            ->groupBy(fn (array $c) => $c['deck']['subject']['id']);
        $reviewMinutesPerCard = max(1, (int) $prefs->estimated_minutes_per_card);

        foreach ($dueCardsBySubject as $subjectId => $subjectCards) {
            $firstCard = $subjectCards->first();
            $subjectInfo = $firstCard['deck']['subject'];
            $needed = min($prefs->max_block_minutes, max($prefs->min_block_minutes, $subjectCards->count() * $reviewMinutesPerCard));

            foreach (array_keys($freeByDate) as $dateStr) {
                $dailyRemainingCap = $dailyHardCap - $dailyUsed[$dateStr];
                if ($dailyRemainingCap < $needed) {
                    continue;
                }
                foreach ($freeByDate[$dateStr] as $idx => [$s, $e]) {
                    if (($e - $s) >= $needed) {
                        $blockStart = CarbonImmutable::parse("{$dateStr} 00:00:00")->addMinutes($s);
                        $blockEnd = $blockStart->addMinutes($needed);
                        $cardCount = $subjectCards->count();
                        $proposedBlocks[] = [
                            'subject_id' => (int) $subjectId,
                            'subject' => $subjectInfo,
                            'task_id' => null,
                            'task_title' => "{$subjectInfo['code']} Flashcard Review ({$cardCount} due)",
                            'reviewer_id' => null,
                            'scheduled_start' => $blockStart->format('Y-m-d H:i:s'),
                            'scheduled_end' => $blockEnd->format('Y-m-d H:i:s'),
                            'date' => $dateStr,
                            'planned_minutes' => $needed,
                            'block_type' => 'review',
                            'status' => 'proposed',
                            'is_locked' => false,
                            'reason' => "Review {$cardCount} flashcards that are due or need extra practice. Allow about {$reviewMinutesPerCard} minutes per card.",
                        ];
                        $dailyUsed[$dateStr] += $needed;
                        $allocatedTotal += $needed;
                        $nextCursor = $s + $needed + $breakMinutes;
                        if ($nextCursor < $e) {
                            $freeByDate[$dateStr][$idx] = [$nextCursor, $e];
                        } else {
                            unset($freeByDate[$dateStr][$idx]);
                        }
                        $freeByDate[$dateStr] = array_values($freeByDate[$dateStr]);
                        break 2;
                    }
                }
            }
        }

        // Fingerprint used to detect stale plans before accepting
        $fingerprint = hash('sha256', json_encode([
            'v' => self::ALGORITHM_VERSION,
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'replace_unlocked' => $replaceUnlocked,
            'replaced_ids' => $replacedBlockIds,
            'preserved_ids' => $preservedBlocks->pluck('id')->all(),
            'due_review_cards' => array_map(fn ($c) => [$c['id'], $c['version']], $reviewQueue['cards']),
            'blocks' => array_map(fn ($b) => [
                $b['task_id'],
                $b['block_type'],
                $b['subject_id'],
                $b['scheduled_start'],
                $b['scheduled_end'],
                $b['planned_minutes'],
            ], $proposedBlocks),
        ]));

        $totalUsable = $forecast['usable_capacity_minutes'];

        return [
            'algorithm_version' => self::ALGORITHM_VERSION,
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'replace_unlocked' => $replaceUnlocked,
            'fingerprint' => $fingerprint,
            'generated_at' => $now->toIso8601String(),
            'proposed_blocks' => $proposedBlocks,
            'preserved_blocks' => $preservedBlocks->map(fn (StudyBlock $b) => $this->formatBlock($b))->values()->all(),
            'replaced_blocks' => $replacedBlockModels->map(fn (StudyBlock $b) => $this->formatBlock($b))->values()->all(),
            'replaced_block_ids' => $replacedBlockIds,
            'allocated_minutes' => $allocatedTotal,
            'unallocated_workload_minutes' => array_sum(array_column($unallocatedTasks, 'unallocated_minutes')),
            'remaining_capacity_minutes' => max(0, $totalUsable - array_sum($dailyUsed)),
            'unallocated_tasks' => $unallocatedTasks,
            'deadline_conflicts' => $forecast['deadline_shortfalls'],
            'missing_estimate_tasks' => $missingEstimates,
            'forecast' => $forecast,
        ];
    }

    /**
     * Accept a previewed plan safely inside a transaction with server-side regeneration
     * and stale/duplicate protection.
     *
     * @return array{plan: StudyPlan, blocks: array<int, array<string, mixed>>, already_accepted: bool}
     */
    public function accept(
        User $user,
        ?CarbonImmutable $startDate = null,
        int $days = 7,
        bool $replaceUnlocked = true,
        ?string $expectedFingerprint = null,
        ?CarbonImmutable $now = null,
    ): array {
        $now ??= CarbonImmutable::now();

        // Duplicate acceptance guard: if an active plan already matches this exact fingerprint, return it cleanly
        if ($expectedFingerprint) {
            $duplicate = $user->studyPlans()
                ->where('status', 'active')
                ->where('fingerprint', $expectedFingerprint)
                ->first();

            if ($duplicate) {
                $blocks = $duplicate->blocks()->with(['subject:id,name,code,color', 'task:id,title', 'reviewer:id,topic'])->orderBy('scheduled_start')->get();

                return [
                    'plan' => $duplicate,
                    'blocks' => $blocks->map(fn (StudyBlock $b) => $this->formatBlock($b))->all(),
                    'already_accepted' => true,
                ];
            }
        }

        // Re-run scheduler server-side so client cannot inject forged blocks
        $proposal = $this->preview($user, $startDate, $days, $replaceUnlocked, $now);

        if ($expectedFingerprint && $proposal['fingerprint'] !== $expectedFingerprint) {
            abort(409, 'Your tasks, availability, or existing blocks changed since this preview was generated. Refresh the preview before accepting.');
        }

        return DB::transaction(function () use ($user, $proposal, $replaceUnlocked, $now): array {
            if ($replaceUnlocked && ! empty($proposal['replaced_block_ids'])) {
                $user->studyBlocks()
                    ->whereIn('id', $proposal['replaced_block_ids'])
                    ->where('is_locked', false)
                    ->where('status', 'scheduled')
                    ->update(['status' => 'cancelled']);
            }

            $user->studyPlans()
                ->where('status', 'active')
                ->where('period_start', '<=', $proposal['period_end'])
                ->where('period_end', '>=', $proposal['period_start'])
                ->update(['status' => 'superseded']);

            $plan = $user->studyPlans()->create([
                'period_start' => $proposal['period_start'],
                'period_end' => $proposal['period_end'],
                'status' => 'active',
                'generated_at' => $now,
                'algorithm_version' => self::ALGORITHM_VERSION,
                'fingerprint' => $proposal['fingerprint'],
                'metadata' => [
                    'allocated_minutes' => $proposal['allocated_minutes'],
                    'unallocated_workload_minutes' => $proposal['unallocated_workload_minutes'],
                    'missing_estimate_count' => count($proposal['missing_estimate_tasks']),
                ],
            ]);

            $created = [];
            foreach ($proposal['proposed_blocks'] as $pb) {
                $block = $user->studyBlocks()->create([
                    'study_plan_id' => $plan->id,
                    'subject_id' => $pb['subject_id'],
                    'task_id' => $pb['task_id'],
                    'reviewer_id' => $pb['reviewer_id'],
                    'scheduled_start' => $pb['scheduled_start'],
                    'scheduled_end' => $pb['scheduled_end'],
                    'planned_minutes' => $pb['planned_minutes'],
                    'block_type' => $pb['block_type'],
                    'status' => 'scheduled',
                    'is_locked' => false,
                    'reason' => $pb['reason'],
                ]);
                $block->load(['subject:id,name,code,color', 'task:id,title', 'reviewer:id,topic']);
                $created[] = $this->formatBlock($block);
            }

            return [
                'plan' => $plan,
                'blocks' => $created,
                'already_accepted' => false,
            ];
        });
    }

    /**
     * Build a minimal-disruption rescheduling proposal showing diffs against current accepted blocks.
     *
     * @return array<string, mixed>
     */
    public function previewReschedule(User $user, int $days = 7, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $proposal = $this->preview($user, $now, $days, true, $now);

        $currentUnlocked = $user->studyBlocks()
            ->with(['subject:id,name,code,color', 'task:id,title', 'reviewer:id,topic'])
            ->whereIn('id', $proposal['replaced_block_ids'])
            ->orderBy('scheduled_start')
            ->get()
            ->map(fn (StudyBlock $b) => $this->formatBlock($b))
            ->values()
            ->all();

        $missedRecent = $user->studyBlocks()
            ->with(['subject:id,name,code,color', 'task:id,title'])
            ->where('status', 'missed')
            ->where('scheduled_start', '>=', $now->subDays(7)->startOfDay())
            ->get()
            ->map(fn (StudyBlock $b) => $this->formatBlock($b))
            ->values()
            ->all();

        return [
            ...$proposal,
            'removed_blocks' => $currentUnlocked,
            'missed_blocks' => $missedRecent,
            'summary' => count($missedRecent) > 0
                ? 'Proposed adjustments account for '.count($missedRecent).' missed block(s) while preserving all locked and completed blocks.'
                : 'Revised proposal keeps locked and completed blocks untouched and updates unlocked future blocks.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function formatBlock(StudyBlock $b): array
    {
        return [
            'id' => $b->id,
            'study_plan_id' => $b->study_plan_id,
            'recovery_plan_id' => $b->recovery_plan_id,
            'rescheduled_from_block_id' => $b->rescheduled_from_block_id,
            'subject_id' => $b->subject_id,
            'task_id' => $b->task_id,
            'reviewer_id' => $b->reviewer_id,
            'scheduled_start' => $b->scheduled_start?->format('Y-m-d H:i:s'),
            'scheduled_end' => $b->scheduled_end?->format('Y-m-d H:i:s'),
            'date' => $b->scheduled_start?->toDateString(),
            'planned_minutes' => (int) $b->planned_minutes,
            'block_type' => $b->block_type,
            'status' => $b->status,
            'is_locked' => (bool) $b->is_locked,
            'reason' => $b->reason,
            'completed_at' => $b->completed_at?->toIso8601String(),
            'subject' => $b->subject ? [
                'id' => $b->subject->id,
                'name' => $b->subject->name,
                'code' => $b->subject->code,
                'color' => $b->subject->color,
            ] : null,
            'task' => $b->task ? ['id' => $b->task->id, 'title' => $b->task->title] : null,
            'reviewer' => $b->reviewer ? ['id' => $b->reviewer->id, 'topic' => $b->reviewer->topic] : null,
        ];
    }
}
