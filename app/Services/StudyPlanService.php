<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class StudyPlanService
{
    public function __construct(
        private readonly StudyLoadService $studyLoadService,
        private readonly TaskRiskService $taskRiskService,
    ) {}

    /**
     * Generate a clean, rule-based Today's Recommended Study Plan.
     *
     * @return array{
     *     total_minutes: int,
     *     generated_at: string,
     *     summary: string,
     *     blocks: array<int, array<string, mixed>>,
     *     neglected_subject_alert: string|null,
     * }
     */
    public function generateForUser(User $user, ?Collection $subjects = null): array
    {
        $subjects ??= $user->subjects()->active()->with(['tasks.subject', 'reviewers.subject', 'studySessions'])->get();
        $weekStart = CarbonImmutable::today()->startOfWeek()->toDateString();

        $activeTasks = $subjects->flatMap->tasks->where('status', '!=', 'Completed');
        $rankedTasks = $this->studyLoadService->rankTasks($activeTasks);

        $blocks = [];
        $usedSubjectIds = [];

        // 1. Top 2 highest-priority tasks
        foreach ($rankedTasks->take(2) as $ranked) {
            $blocks[] = [
                'id' => 'task-'.$ranked['task_id'],
                'category' => 'task',
                'title' => $ranked['title'],
                'duration_minutes' => $ranked['suggested_minutes'],
                'risk_label' => $ranked['risk_label'],
                'subject' => $ranked['subject'],
                'task_id' => $ranked['task_id'],
                'reviewer_id' => null,
                'reason' => $ranked['reason'],
                'action_label' => 'Start Focus',
            ];
            if ($ranked['subject']) {
                $usedSubjectIds[$ranked['subject']['id']] = true;
            }
        }

        // 2. Weak topic review block (prioritize subjects with upcoming quiz/exam)
        $weakReviewers = $subjects->flatMap->reviewers
            ->filter(fn ($r) => $r->isWeak())
            ->sortBy(function ($r) use ($activeTasks): int {
                $hasAssessment = $activeTasks
                    ->where('subject_id', $r->subject_id)
                    ->whereIn('task_type', ['Quiz', 'Exam'])
                    ->isNotEmpty();

                $weight = $r->confidence_level === 'not_understood' ? 0 : 10;

                return $hasAssessment ? $weight : $weight + 20;
            })
            ->values();

        $neglectedAlert = null;
        foreach ($subjects as $subject) {
            $weekMinutes = $subject->studySessions
                ->filter(fn ($s) => $s->session_date && $s->session_date->toDateString() >= $weekStart)
                ->sum('duration_minutes');

            $upcomingAssessment = $subject->tasks
                ->where('status', '!=', 'Completed')
                ->first(function ($t): bool {
                    $days = $this->taskRiskService->daysUntilDue($t);

                    return in_array($t->task_type, ['Quiz', 'Exam', 'Assignment', 'Project'], true)
                        && $days !== null && $days >= 0 && $days <= 7;
                });

            if ($weekMinutes === 0 && $upcomingAssessment) {
                $neglectedAlert = "{$subject->name} has no study session this week, yet \"{$upcomingAssessment->title}\" is due soon. Consider reviewing it today.";
                break;
            }
        }

        if ($weakReviewers->isNotEmpty()) {
            $reviewer = $weakReviewers->first();
            $subject = $reviewer->subject;
            $confidenceLabel = $reviewer->confidenceLabel();

            $blocks[] = [
                'id' => 'reviewer-'.$reviewer->id,
                'category' => 'reviewer',
                'title' => "Review: {$reviewer->topic}",
                'duration_minutes' => 30,
                'risk_label' => $reviewer->confidence_level === 'not_understood' ? 'Critical' : 'Needs Attention',
                'subject' => $subject ? [
                    'id' => $subject->id,
                    'name' => $subject->name,
                    'code' => $subject->code,
                    'color' => $subject->color,
                ] : null,
                'task_id' => null,
                'reviewer_id' => $reviewer->id,
                'reason' => "Marked as \"{$confidenceLabel}\" in {$reviewer->title}.",
                'action_label' => 'Review Now',
            ];
            if ($subject) {
                $usedSubjectIds[$subject->id] = true;
            }
        }

        // 3. Third task block (prefer a neglected subject if available)
        $thirdTask = $rankedTasks->skip(2)->first(function (array $t) use ($usedSubjectIds): bool {
            return $t['subject'] && ! isset($usedSubjectIds[$t['subject']['id']]);
        }) ?? $rankedTasks->skip(2)->first();

        if ($thirdTask) {
            $blocks[] = [
                'id' => 'task-'.$thirdTask['task_id'],
                'category' => 'task',
                'title' => $thirdTask['title'],
                'duration_minutes' => min(30, $thirdTask['suggested_minutes']),
                'risk_label' => $thirdTask['risk_label'],
                'subject' => $thirdTask['subject'],
                'task_id' => $thirdTask['task_id'],
                'reviewer_id' => null,
                'reason' => $thirdTask['reason'],
                'action_label' => 'Start Focus',
            ];
        }

        // 4. Quick deadline check-in wrap-up block
        $tomorrowCount = $activeTasks->filter(function ($t): bool {
            $d = $this->taskRiskService->daysUntilDue($t);

            return $d !== null && $d >= 0 && $d <= 2;
        })->count();

        if ($activeTasks->isNotEmpty()) {
            $blocks[] = [
                'id' => 'wrap-up-deadlines',
                'category' => 'planning',
                'title' => 'Review upcoming deadlines & check off progress',
                'duration_minutes' => 10,
                'risk_label' => 'Safe',
                'subject' => null,
                'task_id' => null,
                'reviewer_id' => null,
                'reason' => $tomorrowCount > 0
                    ? "{$tomorrowCount} ".($tomorrowCount === 1 ? 'task is' : 'tasks are').' due within the next 48 hours.'
                    : 'Keep tomorrow organized by updating progress percentages and notes.',
                'action_label' => 'View Timeline',
            ];
        }

        $totalMinutes = array_sum(array_column($blocks, 'duration_minutes'));

        return [
            'total_minutes' => $totalMinutes,
            'generated_at' => now()->toIso8601String(),
            'summary' => count($blocks) > 0
                ? 'Suggested '.round($totalMinutes / 60, 1).'-hour workload prioritizing your riskiest deadlines and weakest topics (adjust based on daily availability).'
                : 'You are all caught up! Add tasks or reviewers to generate a personalized study plan.',
            'blocks' => $blocks,
            'neglected_subject_alert' => $neglectedAlert,
        ];
    }
}
