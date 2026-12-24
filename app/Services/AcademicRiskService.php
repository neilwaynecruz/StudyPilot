<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class AcademicRiskService
{
    public function __construct(
        private readonly TaskRiskService $taskRiskService,
    ) {}

    /**
     * Calculate the student's weekly academic risk level.
     *
     * @return array{
     *     level: string,
     *     score: int,
     *     explanation: string,
     *     recommendation: string,
     *     factors: array<string, int>,
     * }
     */
    public function evaluateForUser(User $user, ?Collection $subjects = null): array
    {
        $subjects ??= $user->subjects()->active()->with(['tasks', 'reviewers', 'studySessions'])->get();
        $weekStart = CarbonImmutable::today()->startOfWeek()->toDateString();

        $activeTasks = $subjects->flatMap->tasks->where('status', '!=', 'Completed');
        $overdueCount = 0;
        $deadlinesThisWeek = 0;
        $hardActiveCount = 0;
        $lowProgressCount = 0;
        $upcomingQuizOrExamSubjectIds = [];

        foreach ($activeTasks as $task) {
            $days = $this->taskRiskService->daysUntilDue($task);

            if ($days !== null && $days < 0) {
                $overdueCount++;
            } elseif ($days !== null && $days <= 7) {
                $deadlinesThisWeek++;
                if (in_array($task->task_type, ['Quiz', 'Exam'], true)) {
                    $upcomingQuizOrExamSubjectIds[$task->subject_id] = true;
                }
            }

            if ($task->difficulty === 'Hard') {
                $hardActiveCount++;
            }

            if ($task->progress < 30 && $days !== null && $days <= 7) {
                $lowProgressCount++;
            }
        }

        $neglectedSubjects = 0;
        $neglectedHardSubjects = 0;
        $weakTopicsBeforeAssessments = 0;

        foreach ($subjects as $subject) {
            $hasActiveTask = $subject->tasks->where('status', '!=', 'Completed')->isNotEmpty();
            $weekMinutes = $subject->studySessions
                ->filter(fn ($s) => $s->session_date && $s->session_date->toDateString() >= $weekStart)
                ->sum('duration_minutes');

            if ($hasActiveTask && $weekMinutes === 0) {
                $neglectedSubjects++;
                if ($subject->difficulty_level === 'Hard') {
                    $neglectedHardSubjects++;
                }
            }

            if (isset($upcomingQuizOrExamSubjectIds[$subject->id])) {
                $weakTopicsBeforeAssessments += $subject->reviewers->filter(fn ($r) => $r->isWeak())->count();
            }
        }

        $score = 0;
        $score += min(40, $overdueCount * 20);
        $score += min(24, $deadlinesThisWeek * 6);
        $score += min(18, $hardActiveCount * 6);
        $score += min(15, $lowProgressCount * 5);
        $score += min(18, $neglectedSubjects * 6 + $neglectedHardSubjects * 4);
        $score += min(15, $weakTopicsBeforeAssessments * 5);

        $score = max(0, min(100, $score));

        $level = match (true) {
            $score >= 76 => 'Critical Week',
            $score >= 52 => 'High Risk',
            $score >= 28 => 'Moderate Risk',
            default => 'Low Risk',
        };

        $parts = [];
        if ($overdueCount > 0) {
            $parts[] = $overdueCount === 1 ? '1 overdue task' : "{$overdueCount} overdue tasks";
        }
        if ($deadlinesThisWeek > 0) {
            $parts[] = $deadlinesThisWeek === 1 ? '1 deadline this week' : "{$deadlinesThisWeek} deadlines this week";
        }
        if ($neglectedHardSubjects > 0) {
            $parts[] = $neglectedHardSubjects === 1
                ? '1 hard subject with no study session'
                : "{$neglectedHardSubjects} hard subjects with no study sessions";
        } elseif ($neglectedSubjects > 0) {
            $parts[] = $neglectedSubjects === 1
                ? '1 active subject with no study session this week'
                : "{$neglectedSubjects} active subjects with no study sessions this week";
        }
        if ($weakTopicsBeforeAssessments > 0) {
            $parts[] = $weakTopicsBeforeAssessments === 1
                ? '1 weak topic before an upcoming quiz/exam'
                : "{$weakTopicsBeforeAssessments} weak topics before upcoming quizzes/exams";
        }

        if (count($parts) > 0) {
            $explanation = 'You have '.implode(', ', array_slice($parts, 0, -1))
                .(count($parts) > 1 ? ', and ' : '')
                .end($parts).'.';
        } else {
            $explanation = 'Your workload is balanced with no overdue tasks or urgent bottlenecks this week.';
        }

        $recommendation = match ($level) {
            'Critical Week' => 'Clear overdue tasks first, defer low-priority work, and run two focused 45-minute sessions today.',
            'High Risk' => 'Follow Today’s Study Plan closely and close at least one urgent task plus one weak topic today.',
            'Moderate Risk' => 'Stay steady by knocking out upcoming deadlines early and logging a session for neglected subjects.',
            default => 'Great momentum! Use spare time to polish reviewers or get ahead of next week’s tasks.',
        };

        return [
            'level' => $level,
            'score' => $score,
            'explanation' => $explanation,
            'recommendation' => $recommendation,
            'factors' => [
                'overdue_tasks' => $overdueCount,
                'deadlines_this_week' => $deadlinesThisWeek,
                'hard_tasks' => $hardActiveCount,
                'low_progress_tasks' => $lowProgressCount,
                'neglected_subjects' => $neglectedSubjects,
                'weak_topics_before_exams' => $weakTopicsBeforeAssessments,
            ],
        ];
    }
}
