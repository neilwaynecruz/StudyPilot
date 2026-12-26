<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;

final class DashboardService
{
    public function __construct(
        private readonly TaskRiskService $taskRiskService,
        private readonly SubjectHealthService $subjectHealthService,
        private readonly StudyLoadService $studyLoadService,
        private readonly AcademicRiskService $academicRiskService,
        private readonly StudyPlanService $studyPlanService,
        private readonly NotificationService $notificationService,
        private readonly WorkloadForecastService $forecastService,
        private readonly AdaptiveSchedulerService $schedulerService,
        private readonly ReviewQueueService $reviewQueueService,
        private readonly ?LearningIntelligenceService $learningIntelligenceService = null,
        private readonly ?RecoveryAssessmentService $recoveryAssessmentService = null,
        private readonly ?MissedBlockDetectionService $missedDetectionService = null,
    ) {}

    /**
     * Compose the full Dashboard command center payload.
     *
     * @suppress PHP6613
     *
     * @return array<string, mixed>
     */
    public function buildForUser(User $user): array
    {
        $now = CarbonImmutable::now();
        $today = $now->startOfDay();
        $weekStart = $today->startOfWeek();

        // Load active (non-archived) subjects graph once and bind parent subject relations without re-querying subjects
        $subjects = $user->subjects()->active()->with(['tasks.subtasks', 'tasks.studySessions', 'reviewers', 'studySessions'])->get();
        foreach ($subjects as $subject) {
            $subject->tasks->each->setRelation('subject', $subject);
            $subject->reviewers->each->setRelation('subject', $subject);
        }
        $reviewQueue = $this->reviewQueueService->build($user, now: $now, includeCards: false);
        $detectedMissed = ($this->missedDetectionService ?? app(MissedBlockDetectionService::class))
            ->detectForUser($user, 7, $now, $subjects);
        $rawBlocks = $detectedMissed['raw_blocks'] ?? collect();

        $this->notificationService->syncForUser($user, $subjects, $reviewQueue, $detectedMissed);
        $allTasks = $subjects->flatMap->tasks;
        $activeTasks = $allTasks->where('status', '!=', 'Completed');
        $completedTasks = $allTasks->where('status', 'Completed');

        [$overdue, $onSchedule] = $activeTasks->partition(fn ($task) => ($this->taskRiskService->daysUntilDue($task) ?? 1) < 0);
        $overdueCount = $overdue->count();
        $inProgressCount = $onSchedule->where('status', 'In Progress')->count();
        $pendingOnlyCount = $onSchedule->count() - $inProgressCount;

        $totalTasks = $allTasks->count();
        $completionRate = $totalTasks > 0 ? (int) round(($completedTasks->count() / $totalTasks) * 100) : 0;

        $dailyMinutes = $user->studySessions()
            ->whereBetween('session_date', [$weekStart->toDateString(), $today->toDateString()])
            ->toBase()
            ->selectRaw('session_date, SUM(duration_minutes) as minutes')
            ->groupBy('session_date')
            ->pluck('minutes', 'session_date');
        $studyMinutesWeek = (int) $dailyMinutes->sum();

        // Build 7-day weekly study chart (Mon-Sun)
        $weeklyStudy = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $weekStart->addDays($i);
            $dayStr = $day->toDateString();
            $mins = (int) $dailyMinutes->get($dayStr, 0);

            $weeklyStudy[] = [
                'date' => $dayStr,
                'label' => $day->format('D'),
                'minutes' => $mins,
                'hours' => round($mins / 60, 2),
            ];
        }

        $subjectHealth = $this->subjectHealthService->evaluateAll($subjects);
        $atRiskSubject = $subjectHealth->first(fn ($s) => $s['health']['label'] === 'At Risk')
            ?? $subjectHealth->first(fn ($s) => $s['health']['label'] === 'Needs Focus');

        $rankedPriorities = $this->studyLoadService->rankTasks($activeTasks)->take(5)->values();

        $upcomingDeadlines = $activeTasks
            ->filter(function ($t): bool {
                $days = $this->taskRiskService->daysUntilDue($t);

                return $days !== null && $days >= -3 && $days <= 14;
            })
            ->sortBy('due_date')
            ->take(6)
            ->map(function ($task): array {
                $risk = $this->taskRiskService->evaluate($task);

                return [
                    'id' => $task->id,
                    'title' => $task->title,
                    'task_type' => $task->task_type,
                    'due_date' => $task->due_date?->toDateString(),
                    'progress' => (int) $task->progress,
                    'priority' => $task->priority,
                    'status' => $task->status,
                    'risk_label' => $risk['risk_label'],
                    'days_until_due' => $risk['days_until_due'],
                    'subject' => $task->subject ? [
                        'id' => $task->subject->id,
                        'name' => $task->subject->name,
                        'code' => $task->subject->code,
                        'color' => $task->subject->color,
                    ] : null,
                ];
            })
            ->values();

        $recentNotifications = $user->appNotifications()
            ->latest()
            ->take(6)
            ->get()
            ->map(fn ($n) => [
                'id' => $n->id,
                'title' => $n->title,
                'message' => $n->message,
                'type' => $n->type,
                'action_url' => $n->action_url,
                'is_read' => (bool) $n->is_read,
                'created_at' => $n->created_at?->toIso8601String(),
            ])
            ->values();

        $weakTopicsCount = $subjects->flatMap->reviewers->filter(fn ($r) => $r->isWeak())->count();
        $academicRisk = $this->academicRiskService->evaluateForUser($user, $subjects);
        $studyPlan = $this->studyPlanService->generateForUser($user, $subjects);
        $forecast = $this->forecastService->forecastForPeriod($user, $today, 7, $now, $rawBlocks, $activeTasks);
        $upcomingExams14d = $activeTasks
            ->filter(fn ($t) => $t->task_type === 'Exam' && $t->due_date
                && $t->due_date->toDateString() >= $now->toDateString()
                && $t->due_date->toDateString() <= $now->addDays(14)->toDateString())
            ->sortBy('due_date')
            ->values();
        $learningIntelligence = ($this->learningIntelligenceService ?? app(LearningIntelligenceService::class))
            ->compactSummaryForUser($user, $now, $upcomingExams14d, $subjects);
        $recoveryAssessment = ($this->recoveryAssessmentService ?? app(RecoveryAssessmentService::class))
            ->assess($user, 7, $now, [
                'detection' => $detectedMissed,
                'forecast' => $forecast,
                'academic_risk' => $academicRisk,
                'review_queue' => $reviewQueue,
                'active_tasks' => $activeTasks,
                'topic_priorities' => [],
                'topic_priorities_count' => (int) ($learningIntelligence['topics_needing_attention'] ?? 0),
            ]);
        $upcomingExamsCount = $activeTasks
            ->filter(fn ($t) => $t->task_type === 'Exam' && ($this->taskRiskService->daysUntilDue($t) ?? 99) >= 0 && ($this->taskRiskService->daysUntilDue($t) ?? 99) <= 21)
            ->count();

        $todayStart = $today->startOfDay();
        $todayEnd = $today->endOfDay();
        $todayBlocks = $rawBlocks
            ->filter(fn ($b) => in_array($b->status, ['scheduled', 'completed'], true)
                && $b->scheduled_start
                && $b->scheduled_start->betweenIncluded($todayStart, $todayEnd))
            ->map(fn ($b) => $this->schedulerService->formatBlock($b))
            ->values();

        return [
            'overview' => [
                'tasks_due_tomorrow' => $activeTasks->filter(fn ($task) => $task->due_date?->toDateString() === $today->addDay()->toDateString())->count(),
                'total_subjects' => $subjects->count(),
                'total_tasks' => $totalTasks,
                'pending_tasks' => $activeTasks->count(),
                'completed_tasks' => $completedTasks->count(),
                'overdue_tasks' => $overdueCount,
                'upcoming_deadlines_count' => $upcomingDeadlines->count(),
                'study_hours_this_week' => round($studyMinutesWeek / 60, 1),
                'study_minutes_this_week' => $studyMinutesWeek,
                'weekly_study_goal_hours' => (int) $user->weekly_study_goal_hours,
                'completion_rate' => $completionRate,
                'weak_topics_count' => $weakTopicsCount,
                'subject_at_risk' => $atRiskSubject,
            ],
            'academic_risk' => $academicRisk,
            'today_priorities' => $rankedPriorities->all(),
            'upcoming_deadlines' => $upcomingDeadlines->all(),
            'subject_health' => $subjectHealth->all(),
            'charts' => [
                'weekly_study' => $weeklyStudy,
                'task_status' => [
                    'Pending' => max(0, $pendingOnlyCount),
                    'In Progress' => $inProgressCount,
                    'Completed' => $completedTasks->count(),
                    'Overdue' => $overdueCount,
                ],
            ],
            'study_plan_preview' => [
                'total_minutes' => $studyPlan['total_minutes'],
                'blocks' => array_slice($studyPlan['blocks'], 0, 4),
            ],
            'today_blocks' => $todayBlocks->all(),
            'learning' => [
                'due_today' => $reviewQueue['counts']['included_today'],
                'overdue_reviews' => $reviewQueue['counts']['overdue'],
                'due_learning' => $reviewQueue['counts']['due_learning'],
                'new_available' => $reviewQueue['counts']['new_available'],
                'remaining_backlog' => $reviewQueue['counts']['remaining_backlog'],
                'upcoming_exams_count' => $upcomingExamsCount,
            ],
            'learning_intelligence' => $learningIntelligence,
            'recovery' => [
                'status' => $recoveryAssessment['status'],
                'status_label' => $recoveryAssessment['status_label'],
                'needs_recovery' => (bool) $recoveryAssessment['needs_recovery'],
                'missed_count' => (int) ($recoveryAssessment['summary']['total_needing_attention'] ?? 0),
                'missed_shortfall_minutes' => (int) ($recoveryAssessment['summary']['missed_shortfall_minutes'] ?? 0),
                'recommended_strategy' => $recoveryAssessment['recommended_strategy'],
                'explanation' => $recoveryAssessment['explanation'],
            ],
            'forecast_summary' => [
                'classification' => $forecast['classification'],
                'utilization_percent' => $forecast['utilization_percent'],
                'usable_capacity_minutes' => $forecast['usable_capacity_minutes'],
                'estimated_workload_minutes' => $forecast['estimated_workload_minutes'],
                'unallocated_workload_minutes' => $forecast['unallocated_workload_minutes'],
                'shortfalls_count' => count($forecast['deadline_shortfalls']),
                'has_availability_configured' => $forecast['has_availability_configured'],
                'explanation' => $forecast['explanation'],
            ],
            'recent_notifications' => $recentNotifications->all(),
            'unread_notifications_count' => $user->appNotifications()->where('is_read', false)->count(),
        ];
    }
}
