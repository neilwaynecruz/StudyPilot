<?php

namespace App\Services;

use App\Models\StudySession;
use App\Models\Task;
use Illuminate\Support\Collection;

/**
 * Calculates true remaining task workload without double-counting missed study blocks.
 * Respects task completion, subtask progress floor, logged study sessions, and preserved future blocks.
 */
final class RemainingWorkloadService
{
    public function __construct(
        private readonly WorkloadForecastService $forecastService,
    ) {}

    /**
     * Compute true remaining minutes for a task (0 when completed, null when missing estimated_hours).
     *
     * @param  Collection<int, StudySession>|null  $sessionsOverride
     * @return array{
     *   remaining_minutes: ?int,
     *   base_remaining_minutes: ?int,
     *   effective_progress_percent: int,
     *   logged_session_minutes: int,
     *   subtasks_total: int,
     *   subtasks_completed: int,
     *   is_completed: bool,
     *   missing_estimate: bool
     * }
     */
    public function evaluateTask(Task $task, ?Collection $sessionsOverride = null): array
    {
        $subtasks = $task->relationLoaded('subtasks') ? $task->subtasks : $task->subtasks()->get();
        $subtasksTotal = $subtasks->count();
        $subtasksDone = $subtasks->where('is_completed', true)->count();

        $sessions = $sessionsOverride ?? ($task->relationLoaded('studySessions') ? $task->studySessions : $task->studySessions()->get());
        $loggedMinutes = (int) $sessions->sum('duration_minutes');

        if ($task->status === 'Completed' || (int) $task->progress >= 100) {
            return [
                'remaining_minutes' => 0,
                'base_remaining_minutes' => 0,
                'effective_progress_percent' => 100,
                'logged_session_minutes' => $loggedMinutes,
                'subtasks_total' => $subtasksTotal,
                'subtasks_completed' => $subtasksDone,
                'is_completed' => true,
                'missing_estimate' => false,
            ];
        }

        $baseRemaining = $this->forecastService->remainingMinutes($task);
        $subtaskPct = $subtasksTotal > 0 ? (int) round(($subtasksDone / $subtasksTotal) * 100) : 0;
        $effectiveProgress = max((int) $task->progress, $subtaskPct);

        if ($baseRemaining === null) {
            return [
                'remaining_minutes' => null,
                'base_remaining_minutes' => null,
                'effective_progress_percent' => $effectiveProgress,
                'logged_session_minutes' => $loggedMinutes,
                'subtasks_total' => $subtasksTotal,
                'subtasks_completed' => $subtasksDone,
                'is_completed' => false,
                'missing_estimate' => true,
            ];
        }

        $totalEstimatedMinutes = (int) ceil((float) $task->estimated_hours * 60);
        $progressBasedRemaining = (int) ceil($totalEstimatedMinutes * max(0, 100 - $effectiveProgress) / 100);

        // If the student logged real study sessions directly on this task without updating the progress slider,
        // credit the session time conservatively without letting it zero out an unfinished task completely.
        $sessionBasedRemaining = $loggedMinutes > 0
            ? max(15, $totalEstimatedMinutes - $loggedMinutes)
            : $progressBasedRemaining;

        $effectiveRemaining = min($progressBasedRemaining, $sessionBasedRemaining);

        return [
            'remaining_minutes' => max(0, $effectiveRemaining),
            'base_remaining_minutes' => $baseRemaining,
            'effective_progress_percent' => $effectiveProgress,
            'logged_session_minutes' => $loggedMinutes,
            'subtasks_total' => $subtasksTotal,
            'subtasks_completed' => $subtasksDone,
            'is_completed' => false,
            'missing_estimate' => false,
        ];
    }

    /**
     * Net remaining minutes for a task after accounting for already-preserved (locked/manual) future blocks.
     */
    public function netRemainingMinutes(Task $task, int $alreadyPreservedMinutes = 0, ?Collection $sessionsOverride = null): ?int
    {
        $eval = $this->evaluateTask($task, $sessionsOverride);
        if ($eval['remaining_minutes'] === null) {
            return null;
        }

        return max(0, $eval['remaining_minutes'] - max(0, $alreadyPreservedMinutes));
    }
}
