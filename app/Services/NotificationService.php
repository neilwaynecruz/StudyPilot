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
        private readonly ReviewQueueService $reviewQueueService,
        private readonly ?MissedBlockDetectionService $missedDetectionService = null,
    ) {}

    /**
     * Synchronize rule-based smart notifications idempotently using dedupe_key.
     *
     * @param  array<string, mixed>|null  $reviewQueue
     * @param  array<string, mixed>|null  $detectedMissed
     */
    public function syncForUser(
        User $user,
        ?Collection $subjects = null,
        ?array $reviewQueue = null,
        ?array $detectedMissed = null,
    ): void {
        $today = CarbonImmutable::today();
        $todayStr = $today->toDateString();
        $weekStart = $today->startOfWeek()->toDateString();

        $subjects ??= $user->subjects()->active()->with(['tasks', 'reviewers', 'studySessions'])->get();
        $activeTasks = $subjects->flatMap->tasks->where('status', '!=', 'Completed');
        $studyReminders = $user->study_reminders ?? true;

        $pendingInserts = [];
        $resolvedPrefixes = [];

        if (! $studyReminders) {
            $user->appNotifications()->where('is_read', false)
                ->whereIn('type', ['study_suggestion', 'weak_topic'])->update(['is_read' => true]);
        }

        // 1. Overdue summary warning (auto-resolve stale alerts once cleared)
        $overdueTasks = $activeTasks->filter(fn ($t) => ($this->taskRiskService->daysUntilDue($t) ?? 1) < 0);
        if ($overdueTasks->isNotEmpty()) {
            $count = $overdueTasks->count();
            $first = $overdueTasks->sortBy('due_date')->first();
            $pendingInserts["overdue-{$todayStr}"] = [
                'title' => $count === 1 ? '1 overdue task needs attention' : "You have {$count} overdue tasks",
                'message' => "Start with \"{$first->title}\" ({$first->progress}% complete) to recover your schedule.",
                'type' => 'overdue_warning',
                'action_url' => '/tasks?status=Overdue',
            ];
        } else {
            $resolvedPrefixes[] = 'overdue-%';
        }

        // 2. Deadline reminders & critical task alerts (due today/tomorrow)
        foreach ($activeTasks as $task) {
            $risk = $this->taskRiskService->evaluate($task);
            $days = $risk['days_until_due'];

            if ($days === 0 || $days === 1) {
                $when = $days === 0 ? 'due today' : 'due tomorrow';
                $pendingInserts["due-{$task->id}-{$todayStr}"] = [
                    'title' => "{$task->title} is {$when}",
                    'message' => $risk['risk_reason'],
                    'type' => 'deadline_reminder',
                    'action_url' => "/tasks/{$task->id}",
                ];
            } elseif ($risk['risk_label'] === 'Critical') {
                $pendingInserts["critical-{$task->id}-{$todayStr}"] = [
                    'title' => "Critical task: {$task->title}",
                    'message' => $risk['risk_reason'],
                    'type' => 'deadline_reminder',
                    'action_url' => "/tasks/{$task->id}",
                ];
            }
        }

        // 3. Subject risk & neglected subject alerts
        foreach ($subjects as $subject) {
            $health = $this->subjectHealthService->evaluate($subject);
            $weekMinutes = $subject->studySessions
                ->filter(fn ($s) => $s->session_date && $s->session_date->toDateString() >= $weekStart)
                ->sum('duration_minutes');

            if ($health['label'] === 'At Risk') {
                $pendingInserts["subject-risk-{$subject->id}-{$weekStart}"] = [
                    'title' => "{$subject->name} is At Risk ({$health['score']}%)",
                    'message' => $health['explanation'],
                    'type' => 'subject_risk',
                    'action_url' => "/subjects/{$subject->id}",
                ];
            } elseif ($studyReminders && $health['metrics']['pending_tasks'] > 0 && $weekMinutes === 0) {
                $pendingInserts["neglected-{$subject->id}-{$weekStart}"] = [
                    'title' => "{$subject->code} has no study session this week",
                    'message' => "You still have {$health['metrics']['pending_tasks']} pending task(s) in {$subject->name}. Schedule a quick session today.",
                    'type' => 'study_suggestion',
                    'action_url' => "/study-sessions?subject_id={$subject->id}",
                ];
            }
        }

        // 4. Weak topic alert
        $weakCount = $subjects->flatMap->reviewers->filter(fn ($r) => $r->isWeak())->count();
        if ($studyReminders && $weakCount > 0) {
            $firstWeak = $subjects->flatMap->reviewers->first(fn ($r) => $r->isWeak());
            $pendingInserts["weak-topics-{$weekStart}"] = [
                'title' => $weakCount === 1 ? '1 weak topic flagged for review' : "{$weakCount} weak topics flagged for review",
                'message' => "Focus on \"{$firstWeak->topic}\" — marked as \"{$firstWeak->confidenceLabel()}\".",
                'type' => 'weak_topic',
                'action_url' => '/reviewers?weak=1',
            ];
        }

        // 4b. Grouped flashcard review reminder (auto-resolved when zero due)
        $queue = $reviewQueue ?? ($studyReminders ? $this->reviewQueueService->build($user, includeCards: false) : null);
        $counts = $queue['counts'] ?? ['overdue' => 0, 'due_learning' => 0, 'due_review' => 0];
        $dueReviewTotal = $counts['overdue'] + $counts['due_learning'] + $counts['due_review'];
        if ($studyReminders && $dueReviewTotal > 0) {
            $pendingInserts["flashcards-due-{$todayStr}"] = [
                'title' => $dueReviewTotal === 1 ? '1 flashcard due for review' : "{$dueReviewTotal} flashcards due for review",
                'message' => $counts['overdue'] > 0
                    ? "{$counts['overdue']} overdue review(s) waiting in your active recall queue."
                    : 'Keep intervals fresh with a quick active recall session today.',
                'type' => 'study_suggestion',
                'action_url' => '/flashcards/practice',
            ];
        } else {
            $resolvedPrefixes[] = 'flashcards-due-%';
        }

        // 4c. Upcoming exam preparation reminder (<= 7 days)
        foreach ($activeTasks->where('task_type', 'Exam') as $examTask) {
            $days = $this->taskRiskService->daysUntilDue($examTask);
            if ($days !== null && $days >= 0 && $days <= 7) {
                $pendingInserts["exam-prep-{$examTask->id}-{$weekStart}"] = [
                    'title' => "Exam prep: {$examTask->title}",
                    'message' => $days === 0 ? 'Exam is today — run a quick coverage check.' : "Exam is in {$days} day(s). Review linked topics and due flashcards.",
                    'type' => 'deadline_reminder',
                    'action_url' => "/exam-prep?task_id={$examTask->id}",
                ];
            }
        }

        // 4d. Calm daily recovery suggestion when missed study blocks can be rescheduled (at most 1/day)
        $detected = $detectedMissed ?? ($this->missedDetectionService ?? app(MissedBlockDetectionService::class))
            ->detectForUser($user);
        $missedActionableCount = (int) (($detected['counts']['actionable_missed'] ?? 0)
            + ($detected['counts']['partially_completed'] ?? 0));
        if ($studyReminders && $missedActionableCount > 0) {
            $pendingInserts["recovery-{$todayStr}"] = [
                'title' => $missedActionableCount === 1
                    ? '1 missed study block can be rescheduled'
                    : "{$missedActionableCount} missed study blocks can be rescheduled",
                'message' => 'Review your remaining workload and pick a recovery schedule when ready.',
                'type' => 'study_suggestion',
                'action_url' => '/recovery',
            ];
        } else {
            $resolvedPrefixes[] = 'recovery-%';
        }

        $completedThisWeek = $subjects->flatMap->tasks
            ->filter(fn ($t) => $t->status === 'Completed' && $t->completed_at && $t->completed_at->toDateString() >= $weekStart)
            ->count();

        if (($user->weekly_progress_summaries ?? true) && $completedThisWeek >= 3) {
            $pendingInserts["weekly-wins-{$weekStart}"] = [
                'title' => "You completed {$completedThisWeek} tasks this week",
                'message' => 'See what you got done in your weekly review.',
                'type' => 'achievement',
                'action_url' => '/weekly-review',
            ];
        }

        // Single batched auto-resolve query for cleared alert categories
        if ($resolvedPrefixes !== []) {
            $user->appNotifications()
                ->where('is_read', false)
                ->where(function ($q) use ($resolvedPrefixes): void {
                    foreach ($resolvedPrefixes as $idx => $prefix) {
                        if ($idx === 0) {
                            $q->where('dedupe_key', 'like', $prefix);
                        } else {
                            $q->orWhere('dedupe_key', 'like', $prefix);
                        }
                    }
                })
                ->update(['is_read' => true]);
        }

        // Single batched insertOrIgnore for all new notifications (avoids N+1 firstOrCreate round-trips)
        if ($pendingInserts !== []) {
            $nowTs = now();
            $rows = [];
            foreach ($pendingInserts as $dedupeKey => $item) {
                $rows[] = [
                    'user_id' => $user->id,
                    'dedupe_key' => $dedupeKey,
                    'title' => $item['title'],
                    'message' => $item['message'],
                    'type' => $item['type'],
                    'action_url' => $item['action_url'],
                    'is_read' => false,
                    'created_at' => $nowTs,
                    'updated_at' => $nowTs,
                ];
            }
            AppNotification::insertOrIgnore($rows);
        }
    }
}
