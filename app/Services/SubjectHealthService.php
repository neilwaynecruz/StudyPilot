<?php

namespace App\Services;

use App\Models\Subject;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class SubjectHealthService
{
    public function __construct(
        private readonly TaskRiskService $taskRiskService,
    ) {}

    /**
     * Evaluate rule-based health score (0-100) for a subject.
     *
     * Expects tasks, reviewers, and studySessions relationships to be loaded (or accessible).
     *
     * @return array{
     *     score: int|null,
     *     label: string,
     *     explanation: string,
     *     metrics: array{
     *         total_tasks: int,
     *         completed_tasks: int,
     *         pending_tasks: int,
     *         overdue_tasks: int,
     *         upcoming_deadlines: int,
     *         avg_progress: int,
     *         completion_rate: int,
     *         study_minutes_week: int,
     *         study_hours_total: float,
     *         reviewer_count: int,
     *         weak_topics_count: int,
     *         avg_confidence_pct: int,
     *     }
     * }
     */
    public function evaluate(Subject $subject): array
    {
        $tasks = $subject->relationLoaded('tasks') ? $subject->tasks : $subject->tasks()->get();
        $reviewers = $subject->relationLoaded('reviewers') ? $subject->reviewers : $subject->reviewers()->get();
        $sessions = $subject->relationLoaded('studySessions') ? $subject->studySessions : $subject->studySessions()->get();

        $weekStart = CarbonImmutable::today()->startOfWeek();

        $totalTasks = $tasks->count();
        $completedTasks = $tasks->where('status', 'Completed')->count();
        $activeTasks = $tasks->where('status', '!=', 'Completed');
        $pendingTasks = $activeTasks->count();

        $overdueTasks = $activeTasks->filter(fn ($t) => ($this->taskRiskService->daysUntilDue($t) ?? 1) < 0)->count();
        $upcomingDeadlines = $activeTasks->filter(function ($t): bool {
            $days = $this->taskRiskService->daysUntilDue($t);

            return $days !== null && $days >= 0 && $days <= 7;
        })->count();

        $avgProgress = $totalTasks > 0
            ? (int) round($tasks->avg('progress'))
            : 100;

        $completionRate = $totalTasks > 0
            ? (int) round(($completedTasks / $totalTasks) * 100)
            : 100;

        $studyMinutesWeek = (int) $sessions
            ->filter(fn ($s) => $s->session_date && $s->session_date->toDateString() >= $weekStart->toDateString())
            ->sum('duration_minutes');

        $studyHoursTotal = round($sessions->sum('duration_minutes') / 60, 1);

        $reviewerCount = $reviewers->count();
        $weakTopicsCount = $reviewers->filter(fn ($r) => $r->isWeak())->count();

        if ($totalTasks === 0 && $reviewerCount === 0 && $sessions->isEmpty()) {
            return [
                'score' => null,
                'label' => 'Insufficient Data',
                'explanation' => 'Add a task, study note, or study session to start seeing subject progress.',
                'metrics' => [
                    'total_tasks' => 0,
                    'completed_tasks' => 0,
                    'pending_tasks' => 0,
                    'overdue_tasks' => 0,
                    'upcoming_deadlines' => 0,
                    'avg_progress' => 0,
                    'completion_rate' => 0,
                    'study_minutes_week' => 0,
                    'study_hours_total' => 0.0,
                    'reviewer_count' => 0,
                    'weak_topics_count' => 0,
                    'avg_confidence_pct' => 0,
                ],
            ];
        }

        $confidenceMap = [
            'not_understood' => 15,
            'little' => 45,
            'can_explain' => 78,
            'ready' => 100,
        ];

        $avgConfidencePct = $reviewerCount > 0
            ? (int) round($reviewers->avg(fn ($r) => $confidenceMap[$r->confidence_level] ?? 45))
            : 75;

        // Weighted health formula (starts at 100 with transparent deductions)
        $score = 100;
        $notes = [];

        if ($overdueTasks > 0) {
            $penalty = min(36, $overdueTasks * 18);
            $score -= $penalty;
            $notes[] = $overdueTasks === 1 ? '1 overdue task' : "{$overdueTasks} overdue tasks";
        }

        if ($totalTasks > 0) {
            // Up to -22 for low average progress
            $progressPenalty = (int) round(((100 - $avgProgress) / 100) * 22);
            $score -= $progressPenalty;
            if ($avgProgress < 50) {
                $notes[] = "low average task progress ({$avgProgress}%)";
            }
        }

        if ($upcomingDeadlines >= 2 && $avgProgress < 70) {
            $score -= min(12, ($upcomingDeadlines - 1) * 5);
            $notes[] = "{$upcomingDeadlines} deadlines due within 7 days";
        }

        // Study time engagement (expect at least 60 min/week when there are active tasks or hard difficulty)
        if ($pendingTasks > 0 && $studyMinutesWeek === 0) {
            $penalty = $subject->difficulty_level === 'Hard' ? 16 : 10;
            $score -= $penalty;
            $notes[] = 'no study sessions logged this week';
        } elseif ($studyMinutesWeek >= 120) {
            $score += 6;
        } elseif ($studyMinutesWeek >= 60) {
            $score += 3;
        }

        if ($weakTopicsCount > 0) {
            $score -= min(16, $weakTopicsCount * 6);
            $notes[] = $weakTopicsCount === 1 ? '1 weak reviewer topic' : "{$weakTopicsCount} weak reviewer topics";
        }

        if ($totalTasks > 0 && $completionRate === 100 && $weakTopicsCount === 0) {
            $score = max($score, 92);
        }

        $score = max(0, min(100, $score));

        $label = match (true) {
            $score >= 78 => 'Healthy',
            $score >= 58 => 'Needs Focus',
            default => 'At Risk',
        };

        if (count($notes) > 0) {
            $explanation = 'Score affected by '.implode(', ', $notes).'.';
        } elseif ($totalTasks === 0 && $reviewerCount === 0) {
            $explanation = 'You’ve logged study time here. Add tasks to see what needs your attention.';
        } elseif ($totalTasks > 0 && $completedTasks === $totalTasks) {
            $explanation = 'All the tasks you added for this subject are complete.';
        } else {
            $explanation = 'Nothing urgent is flagged for this subject. Check your tasks and notes for the next step.';
        }

        return [
            'score' => $score,
            'label' => $label,
            'explanation' => $explanation,
            'metrics' => [
                'total_tasks' => $totalTasks,
                'completed_tasks' => $completedTasks,
                'pending_tasks' => $pendingTasks,
                'overdue_tasks' => $overdueTasks,
                'upcoming_deadlines' => $upcomingDeadlines,
                'avg_progress' => $avgProgress,
                'completion_rate' => $completionRate,
                'study_minutes_week' => $studyMinutesWeek,
                'study_hours_total' => $studyHoursTotal,
                'reviewer_count' => $reviewerCount,
                'weak_topics_count' => $weakTopicsCount,
                'avg_confidence_pct' => $avgConfidencePct,
            ],
        ];
    }

    /**
     * Evaluate health for a collection of subjects.
     *
     * @param  Collection<int, Subject>  $subjects
     * @return Collection<int, array<string, mixed>>
     */
    public function evaluateAll(Collection $subjects): Collection
    {
        return $subjects->map(function (Subject $subject): array {
            return [
                'id' => $subject->id,
                'name' => $subject->name,
                'code' => $subject->code,
                'color' => $subject->color,
                'difficulty_level' => $subject->difficulty_level,
                'semester' => $subject->semester,
                'health' => $this->evaluate($subject),
            ];
        })->sortBy(fn (array $item) => $item['health']['score'] ?? 999)->values();
    }
}
