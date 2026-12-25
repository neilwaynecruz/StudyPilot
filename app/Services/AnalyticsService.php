<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;

final class AnalyticsService
{
    public function __construct(
        private readonly SubjectHealthService $subjectHealthService,
        private readonly AcademicRiskService $academicRiskService,
        private readonly TaskRiskService $taskRiskService,
        private readonly AchievementService $achievementService,
        private readonly LearningAnalyticsService $learningAnalyticsService,
    ) {}

    /**
     * Build clean, student-friendly analytics data for charts and summaries.
     *
     * @suppress PHP6613
     *
     * @return array<string, mixed>
     */
    public function buildForUser(User $user): array
    {
        $today = CarbonImmutable::today();
        $subjects = $user->subjects()->with([
            'tasks:id,subject_id,status,due_date,completed_at,progress,task_type,difficulty',
            'reviewers:id,subject_id,confidence_level',
            'studySessions:id,subject_id,session_date,duration_minutes',
        ])->get();
        $allTasks = $subjects->flatMap->tasks;
        $allSessions = $subjects->flatMap->studySessions;
        $allReviewers = $subjects->flatMap->reviewers;

        $totalTasks = $allTasks->count();
        $completedCount = $allTasks->where('status', 'Completed')->count();
        $activeTasks = $allTasks->where('status', '!=', 'Completed');
        $overdueCount = $activeTasks->filter(fn ($t) => ($this->taskRiskService->daysUntilDue($t) ?? 1) < 0)->count();
        $pendingCount = $activeTasks->count();
        $completionRate = $totalTasks > 0 ? (int) round(($completedCount / $totalTasks) * 100) : 0;

        // Study hours per week (last 6 weeks)
        $weeklyTrend = [];
        for ($w = 5; $w >= 0; $w--) {
            $start = $today->startOfWeek()->subWeeks($w);
            $end = $start->endOfWeek();
            $mins = (int) $allSessions
                ->filter(fn ($s) => $s->session_date
                    && $s->session_date->toDateString() >= $start->toDateString()
                    && $s->session_date->toDateString() <= $end->toDateString())
                ->sum('duration_minutes');

            $overdueSnapshot = $allTasks->filter(function ($t) use ($start, $end): bool {
                if (! $t->due_date) {
                    return false;
                }
                $due = $t->due_date->toDateString();
                $dueInWeek = $due >= $start->toDateString() && $due <= $end->toDateString();
                if (! $dueInWeek) {
                    return false;
                }

                return $t->status !== 'Completed'
                    || ($t->completed_at && $t->completed_at->toDateString() > $due);
            })->count();

            $weeklyTrend[] = [
                'label' => $w === 0 ? 'This wk' : $start->format('M j'),
                'hours' => round($mins / 60, 1),
                'minutes' => $mins,
                'overdue_count' => $overdueSnapshot,
            ];
        }

        // Per-subject breakdown
        $tasksBySubject = $subjects->map(fn ($s) => [
            'id' => $s->id,
            'name' => $s->name,
            'code' => $s->code,
            'color' => $s->color,
            'total_tasks' => $s->tasks->count(),
            'completed_tasks' => $s->tasks->where('status', 'Completed')->count(),
            'pending_tasks' => $s->tasks->where('status', '!=', 'Completed')->count(),
            'study_hours' => round($s->studySessions->sum('duration_minutes') / 60, 1),
        ])->values();

        // Study time balance (this week)
        $weekStart = $today->startOfWeek()->toDateString();
        $weekSessions = $allSessions->filter(fn ($s) => $s->session_date && $s->session_date->toDateString() >= $weekStart);
        $totalWeekMinutes = (int) $weekSessions->sum('duration_minutes');
        $daysElapsed = max(1, $today->dayOfWeekIso);

        $subjectHealth = $this->subjectHealthService->evaluateAll($subjects);
        $weakTopics = $allReviewers->filter(fn ($r) => $r->isWeak())->values();
        $academicRisk = $this->academicRiskService->evaluateForUser($user, $subjects->whereNull('archived_at'));
        $achievements = $this->achievementService->catalogForUser($user);

        $mostStudied = $tasksBySubject->sortByDesc('study_hours')->first();
        $leastStudied = $tasksBySubject->where('study_hours', '>=', 0)->sortBy('study_hours')->first();

        // Planning metrics (actual study sessions are never double-counted with planned minutes)
        $blocks = $user->studyBlocks()->toBase()
            ->selectRaw('status, COUNT(*) as total, SUM(planned_minutes) as minutes')
            ->groupBy('status')->get()->keyBy('status');
        $plannedMinutes = (int) $blocks->only(['scheduled', 'completed', 'missed'])->sum('minutes');
        $completedBlocks = (int) ($blocks->get('completed')->total ?? 0);
        $missedBlocks = (int) ($blocks->get('missed')->total ?? 0);
        $cancelledBlocks = (int) ($blocks->get('cancelled')->total ?? 0);
        $evaluatedBlocks = $completedBlocks + $missedBlocks;
        $blockCompletionRate = $evaluatedBlocks > 0 ? (int) round(($completedBlocks / $evaluatedBlocks) * 100) : null;

        return [
            'summary' => [
                'completion_rate' => $completionRate,
                'total_tasks' => $totalTasks,
                'completed_tasks' => $completedCount,
                'pending_tasks' => $pendingCount,
                'overdue_tasks' => $overdueCount,
                'total_study_hours' => round($allSessions->sum('duration_minutes') / 60, 1),
                'weekly_study_hours' => round($totalWeekMinutes / 60, 1),
                'avg_daily_minutes_week' => (int) round($totalWeekMinutes / $daysElapsed),
                'weak_topics_count' => $weakTopics->count(),
                'reviewers_count' => $allReviewers->count(),
                'most_studied_subject' => $mostStudied,
                'least_studied_subject' => $leastStudied,
            ],
            'planning' => [
                'planned_minutes' => $plannedMinutes,
                'actual_minutes' => (int) $allSessions->sum('duration_minutes'),
                'total_blocks' => (int) $blocks->sum('total'),
                'completed_blocks' => $completedBlocks,
                'missed_blocks' => $missedBlocks,
                'cancelled_blocks' => $cancelledBlocks,
                'block_completion_rate' => $blockCompletionRate,
            ],
            'academic_risk' => $academicRisk,
            'weekly_trend' => $weeklyTrend,
            'tasks_by_subject' => $tasksBySubject,
            'subject_health' => $subjectHealth,
            'learning' => $this->learningAnalyticsService->buildForUser($user),
            'achievements' => $achievements,
        ];
    }
}
