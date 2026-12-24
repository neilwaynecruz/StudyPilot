<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class NotificationService
{
    public function __construct(
        private readonly TaskRiskService $taskRiskService,
        private readonly SubjectHealthService $subjectHealthService,
        private readonly AchievementService $achievementService,
    ) {}

    /**
     * Synchronize rule-based smart notifications idempotently using dedupe_key.
     */
    public function syncForUser(User $user, ?Collection $subjects = null): void
    {
        $today = CarbonImmutable::today();
        $todayStr = $today->toDateString();
        $weekStart = $today->startOfWeek()->toDateString();

        $subjects ??= $user->subjects()->active()->with(['tasks', 'reviewers', 'studySessions'])->get();
        $activeTasks = $subjects->flatMap->tasks->where('status', '!=', 'Completed');

        // 1. Overdue summary warning (auto-resolve stale alerts once cleared)
        $overdueTasks = $activeTasks->filter(fn ($t) => ($this->taskRiskService->daysUntilDue($t) ?? 1) < 0);
        if ($overdueTasks->isNotEmpty()) {
            $count = $overdueTasks->count();
            $first = $overdueTasks->sortBy('due_date')->first();
            $this->upsert(
                $user,
                "overdue-{$todayStr}",
                $count === 1 ? '1 overdue task needs attention' : "You have {$count} overdue tasks",
                "Start with \"{$first->title}\" ({$first->progress}% complete) to recover your schedule.",
                'overdue_warning',
                '/tasks?status=Overdue'
            );
        } else {
            $user->appNotifications()
                ->where('is_read', false)
                ->where('dedupe_key', 'like', 'overdue-%')
                ->update(['is_read' => true]);
        }

        // 2. Deadline reminders & critical task alerts (due today/tomorrow)
        foreach ($activeTasks as $task) {
            $risk = $this->taskRiskService->evaluate($task);
            $days = $risk['days_until_due'];

            if ($days === 0 || $days === 1) {
                $when = $days === 0 ? 'due today' : 'due tomorrow';
                $this->upsert(
                    $user,
                    "due-{$task->id}-{$todayStr}",
                    "{$task->title} is {$when}",
                    $risk['risk_reason'],
                    'deadline_reminder',
                    "/tasks/{$task->id}"
                );
            } elseif ($risk['risk_label'] === 'Critical') {
                $this->upsert(
                    $user,
                    "critical-{$task->id}-{$todayStr}",
                    "Critical task: {$task->title}",
                    $risk['risk_reason'],
                    'deadline_reminder',
                    "/tasks/{$task->id}"
                );
            }
        }

        // 3. Subject risk & neglected subject alerts
        foreach ($subjects as $subject) {
            $health = $this->subjectHealthService->evaluate($subject);
            $weekMinutes = $subject->studySessions
                ->filter(fn ($s) => $s->session_date && $s->session_date->toDateString() >= $weekStart)
                ->sum('duration_minutes');

            if ($health['label'] === 'At Risk') {
                $this->upsert(
                    $user,
                    "subject-risk-{$subject->id}-{$weekStart}",
                    "{$subject->name} is At Risk ({$health['score']}%)",
                    $health['explanation'],
                    'subject_risk',
                    "/subjects/{$subject->id}"
                );
            } elseif ($health['metrics']['pending_tasks'] > 0 && $weekMinutes === 0) {
                $this->upsert(
                    $user,
                    "neglected-{$subject->id}-{$weekStart}",
                    "{$subject->code} has no study session this week",
                    "You still have {$health['metrics']['pending_tasks']} pending task(s) in {$subject->name}. Schedule a quick session today.",
                    'study_suggestion',
                    "/study-sessions?subject_id={$subject->id}"
                );
            }
        }

        // 4. Weak topic alert
        $weakCount = $subjects->flatMap->reviewers->filter(fn ($r) => $r->isWeak())->count();
        if ($weakCount > 0) {
            $firstWeak = $subjects->flatMap->reviewers->first(fn ($r) => $r->isWeak());
            $this->upsert(
                $user,
                "weak-topics-{$weekStart}",
                $weakCount === 1 ? '1 weak topic flagged for review' : "{$weakCount} weak topics flagged for review",
                "Focus on \"{$firstWeak->topic}\" — marked as \"{$firstWeak->confidenceLabel()}\".",
                'weak_topic',
                '/reviewers?weak=1'
            );
        }

        // 5. Achievements sync & notification
        $newlyEarned = $this->achievementService->syncForUser($user);
        foreach ($newlyEarned as $achievement) {
            $this->upsert(
                $user,
                "achievement-{$achievement->slug}",
                "Achievement unlocked: {$achievement->title}",
                $achievement->description,
                'achievement',
                '/analytics'
            );
        }

        // 6. Weekly completion encouragement
        $completedThisWeek = $user->tasks()
            ->where('status', 'Completed')
            ->whereDate('completed_at', '>=', $weekStart)
            ->count();

        if ($completedThisWeek >= 3) {
            $this->upsert(
                $user,
                "weekly-wins-{$weekStart}",
                "You completed {$completedThisWeek} tasks this week",
                'Strong academic momentum — keep closing high-priority items early.',
                'achievement',
                '/analytics'
            );
        }
    }

    private function upsert(
        User $user,
        string $dedupeKey,
        string $title,
        string $message,
        string $type,
        ?string $actionUrl = null
    ): void {
        AppNotification::firstOrCreate(
            ['user_id' => $user->id, 'dedupe_key' => $dedupeKey],
            [
                'title' => $title,
                'message' => $message,
                'type' => $type,
                'action_url' => $actionUrl,
                'is_read' => false,
            ]
        );
    }
}
