<?php

namespace App\Services;

use App\Models\Task;
use Illuminate\Support\Collection;

final class StudyLoadService
{
    public function __construct(
        private readonly TaskRiskService $taskRiskService,
    ) {}

    /**
     * Rank active tasks by transparent rule-based priority score.
     *
     * @param  Collection<int, Task>  $tasks
     * @return Collection<int, array<string, mixed>>
     */
    public function rankTasks(Collection $tasks): Collection
    {
        $priorityWeight = ['High' => 3, 'Medium' => 2, 'Low' => 1];

        return $tasks
            ->where('status', '!=', 'Completed')
            ->map(fn (Task $task) => $this->scoreTask($task))
            ->sort(function (array $a, array $b) use ($priorityWeight): int {
                return ($b['priority_score'] <=> $a['priority_score'])
                    ?: strcmp($a['due_date'] ?? '9999-99-99', $b['due_date'] ?? '9999-99-99')
                    ?: ($b['remaining_hours'] <=> $a['remaining_hours'])
                    ?: (($priorityWeight[$b['priority']] ?? 0) <=> ($priorityWeight[$a['priority']] ?? 0))
                    ?: ($a['task_id'] <=> $b['task_id']);
            })
            ->values();
    }

    /**
     * Score a single active task using the documented Study Load rules.
     *
     * @return array<string, mixed>
     */
    public function scoreTask(Task $task): array
    {
        $days = $this->taskRiskService->daysUntilDue($task);
        $risk = $this->taskRiskService->evaluate($task);
        $subject = $task->relationLoaded('subject') ? $task->subject : $task->subject()->first();

        $score = 0;
        $factors = [];
        $breakdown = [];

        // Deadline urgency
        if ($days !== null) {
            if ($days < 0) {
                $score += 60;
                $breakdown['deadline'] = 60;
                $factors[] = 'overdue by '.abs($days).' '.(abs($days) === 1 ? 'day' : 'days');
            } elseif ($days === 0) {
                $score += 50;
                $breakdown['deadline'] = 50;
                $factors[] = 'due today';
            } elseif ($days === 1) {
                $score += 40;
                $breakdown['deadline'] = 40;
                $factors[] = 'due tomorrow';
            } elseif ($days <= 3) {
                $score += 30;
                $breakdown['deadline'] = 30;
                $factors[] = "due in {$days} days";
            } elseif ($days <= 7) {
                $score += 15;
                $breakdown['deadline'] = 15;
                $factors[] = "due in {$days} days";
            }
        }

        // Priority level
        if ($task->priority === 'High') {
            $score += 20;
            $breakdown['priority'] = 20;
            $factors[] = 'high priority';
        } elseif ($task->priority === 'Medium') {
            $score += 10;
            $breakdown['priority'] = 10;
        }

        // Task difficulty
        if ($task->difficulty === 'Hard') {
            $score += 20;
            $breakdown['difficulty'] = 20;
            $factors[] = 'hard difficulty';
        } elseif ($task->difficulty === 'Moderate') {
            $score += 10;
            $breakdown['difficulty'] = 10;
        }

        // Progress factor
        if ($task->progress < 30) {
            $score += 20;
            $breakdown['progress'] = 20;
            $factors[] = "only {$task->progress}% progress";
        } elseif ($task->progress <= 60) {
            $score += 10;
            $breakdown['progress'] = 10;
        }

        // Subject difficulty
        if ($subject && $subject->difficulty_level === 'Hard') {
            $score += 10;
            $breakdown['subject_difficulty'] = 10;
            $factors[] = "hard subject ({$subject->code})";
        }

        $reason = count($factors) > 0
            ? ucfirst(implode(', ', array_slice($factors, 0, -1))
                .(count($factors) > 1 ? ', and ' : '')
                .end($factors)).'.'
            : 'Scheduled upcoming academic task ready for steady progress.';

        $remainingHours = $task->estimated_hours > 0
            ? round(max(0.1, $task->estimated_hours * (1 - ($task->progress / 100))), 2)
            : 0.0;

        $suggestedMinutes = match (true) {
            $risk['risk_label'] === 'Overdue' => 60,
            $risk['risk_label'] === 'Critical' => 45,
            $risk['risk_label'] === 'Needs Attention' => 35,
            default => 25,
        };

        if ($task->estimated_hours > 0) {
            $remainingMinutes = (int) max(5, ceil(($remainingHours * 60) / 5) * 5);
            $suggestedMinutes = (int) min(60, $remainingMinutes, max(10, round(($remainingHours * 30) / 5) * 5));
        }

        $suggestedAction = match ($risk['risk_label']) {
            'Overdue' => "Tackle this immediately — dedicate {$suggestedMinutes} minutes today to clear the backlog.",
            'Critical' => "Work on this first for at least {$suggestedMinutes} minutes today.",
            'Needs Attention' => "Schedule a {$suggestedMinutes}-minute focus session before the deadline closes in.",
            default => "Spend {$suggestedMinutes} minutes making steady progress to keep it safe.",
        };

        return [
            'task_id' => $task->id,
            'title' => $task->title,
            'task_type' => $task->task_type,
            'priority' => $task->priority,
            'difficulty' => $task->difficulty,
            'progress' => (int) $task->progress,
            'status' => $task->status,
            'due_date' => $task->due_date?->toDateString(),
            'estimated_hours' => (float) $task->estimated_hours,
            'remaining_hours' => $remainingHours,
            'subject' => $subject ? [
                'id' => $subject->id,
                'name' => $subject->name,
                'code' => $subject->code,
                'color' => $subject->color,
                'difficulty_level' => $subject->difficulty_level,
            ] : null,
            'priority_score' => $score,
            'score_breakdown' => $breakdown,
            'risk_label' => $risk['risk_label'],
            'risk_score' => $risk['risk_score'],
            'days_until_due' => $days,
            'suggested_minutes' => $suggestedMinutes,
            'reason' => $reason,
            'suggested_action' => $suggestedAction,
        ];
    }
}
