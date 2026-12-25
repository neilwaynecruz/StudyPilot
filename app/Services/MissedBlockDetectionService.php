<?php

namespace App\Services;

use App\Models\StudyBlock;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Classifies study blocks accurately in Asia/Manila timezone with a 15-minute grace window
 * so active/paused timers and tasks completed outside their block are never falsely flagged as missed.
 */
final class MissedBlockDetectionService
{
    public const GRACE_MINUTES = 15;

    public const LOOKBACK_DAYS = 14;

    public const SESSION_COMPLETION_RATIO = 0.80;

    public function __construct(
        private readonly RemainingWorkloadService $remainingWorkloadService,
    ) {}

    /**
     * Inspect recent and upcoming blocks for a user and classify every block accurately.
     *
     * @return array{
     *   actionable_missed: array<int, array<string, mixed>>,
     *   partially_completed: array<int, array<string, mixed>>,
     *   completed_outside_block: array<int, array<string, mixed>>,
     *   in_progress: array<int, array<string, mixed>>,
     *   upcoming: array<int, array<string, mixed>>,
     *   completed: array<int, array<string, mixed>>,
     *   rescheduled: array<int, array<string, mixed>>,
     *   cancelled: array<int, array<string, mixed>>,
     *   counts: array<string, int>,
     *   total_missed_minutes: int,
     *   total_actionable_shortfall_minutes: int
     * }
     */
    public function detectForUser(
        User $user,
        int $horizonDays = 7,
        ?CarbonImmutable $now = null,
        ?Collection $preloadedSubjects = null,
    ): array {
        $now ??= CarbonImmutable::now();
        $lookbackStart = $now->subDays(self::LOOKBACK_DAYS)->startOfDay();
        $horizonEnd = $now->addDays(max(1, min(28, $horizonDays)) - 1)->endOfDay();

        if ($preloadedSubjects !== null) {
            $subjectsById = $preloadedSubjects->keyBy('id');
            $tasksById = $preloadedSubjects->flatMap->tasks->keyBy('id');
            $reviewersById = $preloadedSubjects->flatMap->reviewers->keyBy('id');

            /** @var Collection<int, StudyBlock> $blocks */
            $blocks = $subjectsById->isEmpty()
                ? collect()
                : $user->studyBlocks()
                    ->with(['studySessions'])
                    ->whereIn('subject_id', $subjectsById->keys())
                    ->whereBetween('scheduled_start', [$lookbackStart, $horizonEnd])
                    ->orderBy('scheduled_start')
                    ->get();

            foreach ($blocks as $block) {
                $block->setRelation('subject', $subjectsById->get($block->subject_id));
                $block->setRelation('task', $block->task_id ? $tasksById->get($block->task_id) : null);
                $block->setRelation('reviewer', $block->reviewer_id ? $reviewersById->get($block->reviewer_id) : null);
            }
        } else {
            /** @var Collection<int, StudyBlock> $blocks */
            $blocks = $user->studyBlocks()
                ->with([
                    'subject:id,name,code,color,archived_at',
                    'task' => fn ($q) => $q->with(['subtasks', 'studySessions']),
                    'reviewer:id,title,topic',
                    'studySessions',
                ])
                ->whereBetween('scheduled_start', [$lookbackStart, $horizonEnd])
                ->whereHas('subject', fn ($q) => $q->whereNull('archived_at'))
                ->orderBy('scheduled_start')
                ->get();
        }

        $buckets = [
            'actionable_missed' => [],
            'partially_completed' => [],
            'completed_outside_block' => [],
            'in_progress' => [],
            'upcoming' => [],
            'completed' => [],
            'rescheduled' => [],
            'cancelled' => [],
        ];

        $graceCutoff = $now->subMinutes(self::GRACE_MINUTES);
        $totalMissedMinutes = 0;
        $totalActionableShortfall = 0;

        foreach ($blocks as $block) {
            $loggedMinutes = (int) $block->studySessions->sum('duration_minutes');
            $planned = max(1, (int) $block->planned_minutes);
            $sessionRatio = $loggedMinutes / $planned;

            $task = $block->task;
            $taskEval = $task ? $this->remainingWorkloadService->evaluateTask($task) : null;
            $taskCompleted = $taskEval !== null && $taskEval['is_completed'];

            $classification = $this->classifyBlock($block, $loggedMinutes, $sessionRatio, $taskCompleted, $now, $graceCutoff);
            $shortfallMinutes = match ($classification) {
                'actionable_missed' => $taskEval && $taskEval['remaining_minutes'] !== null
                    ? min($planned, $taskEval['remaining_minutes'])
                    : $planned,
                'partially_completed' => max(
                    0,
                    $taskEval && $taskEval['remaining_minutes'] !== null
                        ? min($planned - $loggedMinutes, $taskEval['remaining_minutes'])
                        : ($planned - $loggedMinutes)
                ),
                default => 0,
            };

            $item = [
                'id' => $block->id,
                'study_plan_id' => $block->study_plan_id,
                'recovery_plan_id' => $block->recovery_plan_id,
                'rescheduled_from_block_id' => $block->rescheduled_from_block_id,
                'subject_id' => $block->subject_id,
                'task_id' => $block->task_id,
                'reviewer_id' => $block->reviewer_id,
                'scheduled_start' => $block->scheduled_start?->format('Y-m-d H:i:s'),
                'scheduled_end' => $block->scheduled_end?->format('Y-m-d H:i:s'),
                'date' => $block->scheduled_start?->toDateString(),
                'planned_minutes' => $planned,
                'logged_minutes' => $loggedMinutes,
                'shortfall_minutes' => $shortfallMinutes,
                'block_type' => $block->block_type,
                'raw_status' => $block->status,
                'classification' => $classification,
                'is_locked' => (bool) $block->is_locked,
                'reason' => $block->reason,
                'subject' => $block->subject ? [
                    'id' => $block->subject->id,
                    'name' => $block->subject->name,
                    'code' => $block->subject->code,
                    'color' => $block->subject->color,
                ] : null,
                'task' => $task ? [
                    'id' => $task->id,
                    'title' => $task->title,
                    'status' => $task->status,
                    'due_date' => $task->due_date?->toDateString(),
                    'progress' => (int) $task->progress,
                    'remaining_minutes' => $taskEval['remaining_minutes'],
                    'is_completed' => $taskCompleted,
                ] : null,
                'reviewer' => $block->reviewer ? [
                    'id' => $block->reviewer->id,
                    'title' => $block->reviewer->title,
                    'topic' => $block->reviewer->topic,
                ] : null,
                'note' => $this->explainClassification($classification, $loggedMinutes, $planned, $task?->title),
            ];

            $buckets[$classification][] = $item;

            if ($classification === 'actionable_missed' || $classification === 'partially_completed') {
                $totalMissedMinutes += $planned;
                $totalActionableShortfall += $shortfallMinutes;
            }
        }

        return [
            ...$buckets,
            'counts' => [
                'actionable_missed' => count($buckets['actionable_missed']),
                'partially_completed' => count($buckets['partially_completed']),
                'completed_outside_block' => count($buckets['completed_outside_block']),
                'in_progress' => count($buckets['in_progress']),
                'upcoming' => count($buckets['upcoming']),
                'completed' => count($buckets['completed']),
                'rescheduled' => count($buckets['rescheduled']),
                'cancelled' => count($buckets['cancelled']),
            ],
            'total_missed_minutes' => $totalMissedMinutes,
            'total_actionable_shortfall_minutes' => $totalActionableShortfall,
            'raw_blocks' => $blocks,
        ];
    }

    private function classifyBlock(
        StudyBlock $block,
        int $loggedMinutes,
        float $sessionRatio,
        bool $taskCompleted,
        CarbonImmutable $now,
        CarbonImmutable $graceCutoff,
    ): string {
        if ($block->status === 'completed') {
            return 'completed';
        }
        if ($block->status === 'cancelled') {
            return 'cancelled';
        }
        if ($block->status === 'rescheduled') {
            return 'rescheduled';
        }

        $start = $block->scheduled_start ? CarbonImmutable::instance($block->scheduled_start) : null;
        $end = $block->scheduled_end ? CarbonImmutable::instance($block->scheduled_end) : null;

        // Upcoming or inside active + 15-minute grace window (only when status is still 'scheduled')
        if ($block->status === 'scheduled' && $start && $end) {
            if ($start->gt($now)) {
                return 'upcoming';
            }
            if ($end->gt($graceCutoff)) {
                return 'in_progress';
            }
        }

        // Elapsed scheduled block or explicitly marked missed block:
        // Check if actual study sessions or task completion already covered the work!
        if ($sessionRatio >= self::SESSION_COMPLETION_RATIO) {
            return 'completed';
        }
        if ($taskCompleted) {
            return 'completed_outside_block';
        }
        if ($loggedMinutes > 0) {
            return 'partially_completed';
        }

        return 'actionable_missed';
    }

    private function explainClassification(string $classification, int $loggedMinutes, int $planned, ?string $taskTitle): string
    {
        return match ($classification) {
            'actionable_missed' => $taskTitle
                ? "Missed {$planned}m session — \"{$taskTitle}\" still has work left."
                : "Missed {$planned}m study session.",
            'partially_completed' => "Logged {$loggedMinutes}m of {$planned}m — only the rest needs to be moved.",
            'completed_outside_block' => $taskTitle
                ? "Skipped this session, but \"{$taskTitle}\" is already done."
                : 'Already covered by finished work.',
            'in_progress' => 'In progress or wrapping up now.',
            'rescheduled' => 'Moved to a new study time.',
            default => '',
        };
    }
}
