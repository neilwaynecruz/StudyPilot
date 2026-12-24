<?php

namespace App\Services;

use App\Models\Task;
use Carbon\CarbonImmutable;

final class TaskRiskService
{
    /**
     * Evaluate risk level, score (0-100), and plain-English explanation for a task.
     *
     * @return array{risk_label: string, risk_score: int, risk_reason: string, days_until_due: int|null}
     */
    public function evaluate(Task $task): array
    {
        if ($task->status === 'Completed') {
            return [
                'risk_label' => 'Safe',
                'risk_score' => 0,
                'risk_reason' => 'Completed. Great job staying ahead of this deadline.',
                'days_until_due' => $this->daysUntilDue($task),
            ];
        }

        $days = $this->daysUntilDue($task);
        $progress = (int) $task->progress;
        $difficulty = $task->difficulty;
        $priority = $task->priority;

        if ($days !== null && $days < 0) {
            $overdueDays = abs($days);
            $dayWord = $overdueDays === 1 ? 'day' : 'days';

            return [
                'risk_label' => 'Overdue',
                'risk_score' => min(100, 90 + min(10, $overdueDays * 2)),
                'risk_reason' => "Overdue by {$overdueDays} {$dayWord} with {$progress}% progress completed.",
                'days_until_due' => $days,
            ];
        }

        $score = 10;
        $reasons = [];

        if ($days !== null) {
            if ($days === 0) {
                $score += 45;
                $reasons[] = 'due today';
            } elseif ($days === 1) {
                $score += 36;
                $reasons[] = 'due tomorrow';
            } elseif ($days <= 3) {
                $score += 24;
                $reasons[] = "due in {$days} days";
            } elseif ($days <= 7) {
                $score += 12;
                $reasons[] = "due in {$days} days";
            }
        }

        if ($difficulty === 'Hard') {
            $score += 20;
            $reasons[] = 'marked as hard';
        } elseif ($difficulty === 'Moderate') {
            $score += 8;
        }

        if ($priority === 'High') {
            $score += 15;
            $reasons[] = 'high priority';
        } elseif ($priority === 'Medium') {
            $score += 6;
        }

        if ($progress < 30) {
            $score += 20;
            $reasons[] = "only {$progress}% complete";
        } elseif ($progress < 50) {
            $score += 12;
            $reasons[] = "only {$progress}% complete";
        } elseif ($progress < 80) {
            $score += 4;
        } else {
            $score -= 10;
        }

        $score = max(0, min(95, $score));

        if ($days !== null && $days <= 1 && ($difficulty === 'Hard' || $priority === 'High') && $progress < 60) {
            $label = 'Critical';
            $score = max($score, 78);
        } elseif ($days !== null && $days === 0 && $progress < 100) {
            $label = 'Critical';
            $score = max($score, 80);
        } elseif ($days !== null && $days <= 3 && $progress < 50) {
            $label = 'Needs Attention';
            $score = max($score, 52);
        } elseif ($score >= 75) {
            $label = 'Critical';
        } elseif ($score >= 45) {
            $label = 'Needs Attention';
        } else {
            $label = 'Safe';
        }

        $summary = match (true) {
            count($reasons) > 0 => implode(', ', array_slice($reasons, 0, -1))
                .(count($reasons) > 1 ? ', and ' : '')
                .end($reasons),
            default => "deadline is comfortably ahead with {$progress}% progress",
        };

        $reason = match ($label) {
            'Critical' => "Critical: This task is {$summary}.",
            'Needs Attention' => "Needs Attention: This task is {$summary}.",
            default => $days !== null && $days > 7
                ? "Safe: Due in {$days} days with {$progress}% progress — keep a steady pace."
                : "Safe: {$progress}% complete and on track for its deadline.",
        };

        return [
            'risk_label' => $label,
            'risk_score' => $score,
            'risk_reason' => $reason,
            'days_until_due' => $days,
        ];
    }

    public function daysUntilDue(Task $task): ?int
    {
        if (! $task->due_date) {
            return null;
        }

        $today = CarbonImmutable::today();
        $due = CarbonImmutable::parse($task->due_date->toDateString());

        return (int) $today->diffInDays($due, false);
    }
}
