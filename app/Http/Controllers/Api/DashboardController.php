<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AcademicRiskService;
use App\Services\AchievementService;
use App\Services\AdaptiveSchedulerService;
use App\Services\AnalyticsService;
use App\Services\DashboardService;
use App\Services\StudyLoadService;
use App\Services\StudyPlanService;
use App\Services\SyncVersionService;
use App\Services\TaskRiskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardService $service, SyncVersionService $syncVersions): JsonResponse
    {
        $user = $request->user();
        $payload = $syncVersions->rememberForUser(
            $user,
            ['account', 'subjects', 'tasks', 'reviewers', 'sessions', 'planner', 'learning', 'notifications'],
            'dashboard',
            fn (): array => $service->buildForUser($user),
            ttlSeconds: 60,
            timeSliceSeconds: 300,
            storeUnderPostComputeStamp: true,
        );

        return response()->json($payload);
    }

    public function studyLoad(Request $request, StudyLoadService $service): JsonResponse
    {
        $tasks = $request->user()
            ->tasks()
            ->with('subject')
            ->where('status', '!=', 'Completed')
            ->whereHas('subject', fn ($q) => $q->whereNull('archived_at'))
            ->get();

        $ranked = $service->rankTasks($tasks);

        return response()->json([
            'top_priority' => $ranked->first(),
            'ranked_tasks' => $ranked,
            'total_active_tasks' => $ranked->count(),
            'scoring_rules' => [
                ['label' => 'Overdue task', 'points' => '+60'],
                ['label' => 'Due today', 'points' => '+50'],
                ['label' => 'Due tomorrow', 'points' => '+40'],
                ['label' => 'Due within 3 days', 'points' => '+30'],
                ['label' => 'Due within 7 days', 'points' => '+15'],
                ['label' => 'High / Medium priority', 'points' => '+20 / +10'],
                ['label' => 'Hard / Moderate difficulty', 'points' => '+20 / +10'],
                ['label' => 'Progress < 30% / 30–60%', 'points' => '+20 / +10'],
                ['label' => 'Hard subject', 'points' => '+10'],
            ],
        ]);
    }

    public function studyPlan(Request $request, StudyPlanService $service): JsonResponse
    {
        return response()->json($service->generateForUser($request->user()));
    }

    public function academicRisk(Request $request, AcademicRiskService $service): JsonResponse
    {
        return response()->json($service->evaluateForUser($request->user()));
    }

    public function analytics(Request $request, AnalyticsService $service, SyncVersionService $syncVersions): JsonResponse
    {
        $user = $request->user();
        $payload = $syncVersions->rememberForUser(
            $user,
            ['subjects', 'tasks', 'reviewers', 'sessions', 'planner', 'learning', 'reflections'],
            'analytics',
            fn (): array => $service->buildForUser($user),
            ttlSeconds: 120,
        );

        return response()->json($payload);
    }

    public function timeline(Request $request, TaskRiskService $riskService, AdaptiveSchedulerService $scheduler): JsonResponse
    {
        $query = $request->user()->tasks()->with('subject')
            ->whereHas('subject', fn ($q) => $q->whereNull('archived_at'))
            ->orderBy('due_date');

        if ($request->filled('subject_id')) {
            $query->where('subject_id', (int) $request->query('subject_id'));
        }

        if ($request->boolean('hide_completed')) {
            $query->where('status', '!=', 'Completed');
        }

        $items = $query->get()->map(function ($task) use ($riskService): array {
            $risk = $riskService->evaluate($task);

            return [
                'id' => $task->id,
                'title' => $task->title,
                'task_type' => $task->task_type,
                'priority' => $task->priority,
                'difficulty' => $task->difficulty,
                'due_date' => $task->due_date?->toDateString(),
                'progress' => (int) $task->progress,
                'status' => $risk['risk_label'] === 'Overdue' ? 'Overdue' : $task->status,
                'estimated_hours' => (float) $task->estimated_hours,
                'risk_label' => $risk['risk_label'],
                'risk_reason' => $risk['risk_reason'],
                'days_until_due' => $risk['days_until_due'],
                'subject' => $task->subject ? [
                    'id' => $task->subject->id,
                    'name' => $task->subject->name,
                    'code' => $task->subject->code,
                    'color' => $task->subject->color,
                ] : null,
            ];
        })->values();

        $blocksQuery = $request->user()->studyBlocks()
            ->with(['subject:id,name,code,color', 'task:id,title', 'reviewer:id,topic'])
            ->whereIn('status', ['scheduled', 'completed', 'missed'])
            ->whereHas('subject', fn ($q) => $q->whereNull('archived_at'))
            ->orderBy('scheduled_start');

        if ($request->filled('subject_id')) {
            $blocksQuery->where('subject_id', (int) $request->query('subject_id'));
        }

        $blocks = $blocksQuery->get()->map(fn ($b) => $scheduler->formatBlock($b))->values();

        return response()->json(['items' => $items, 'study_blocks' => $blocks]);
    }

    public function achievements(Request $request, AchievementService $service): JsonResponse
    {
        return response()->json($service->progressForUser($request->user(), $request->isMethod('POST')));
    }
}
