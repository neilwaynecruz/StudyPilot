<?php

namespace App\Services;

use App\Models\ExamPreparation;
use App\Models\Flashcard;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;

final class ExamPreparationService
{
    public function __construct(
        private readonly AvailabilityService $availabilityService,
        private readonly ?TopicMasteryService $masteryService = null,
    ) {}

    /**
     * Build transparent, non-predictive exam preparation indicators for an Exam task.
     *
     * @return array<string, mixed>
     */
    public function buildForTask(User $user, Task $task, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $prep = ExamPreparation::query()
            ->with([
                'topics.reviewer:id,title,topic,confidence_level',
                'topics.deck:id,name,subject_id,archived_at',
                'topics.subjectTopic:id,name,parent_id,archived_at',
                'flashcards',
            ])
            ->where('user_id', $user->id)
            ->where('task_id', $task->id)
            ->first();

        $topics = $prep?->topics ?? collect();
        $totalTopics = $topics->count();
        $reviewedTopics = $topics->where('is_reviewed', true)->count();
        $coveragePercent = $totalTopics > 0 ? (int) round(($reviewedTopics / $totalTopics) * 100) : null;

        // Gather linked active flashcards via both linked topic decks and direct card links
        $linkedDeckIds = $topics->pluck('deck_id')->filter()->unique()->values()->all();
        $directCardIds = $prep?->flashcards->pluck('id')->all() ?? [];

        $linkedCards = collect();
        if ($linkedDeckIds !== [] || $directCardIds !== []) {
            $linkedCards = $user->flashcards()
                ->active()
                ->whereHas('deck', fn ($q) => $q->active()->whereHas('subject', fn ($sq) => $sq->active()))
                ->where(function ($q) use ($linkedDeckIds, $directCardIds): void {
                    if ($linkedDeckIds !== []) {
                        $q->orWhereIn('deck_id', $linkedDeckIds);
                    }
                    if ($directCardIds !== []) {
                        $q->orWhereIn('id', $directCardIds);
                    }
                })
                ->get();
        }

        $totalCards = $linkedCards->count();
        $reviewedCards = $linkedCards->filter(fn (Flashcard $c) => $c->last_reviewed_at !== null)->count();
        $flashcardCoverage = $totalCards > 0 ? (int) round(($reviewedCards / $totalCards) * 100) : null;
        $relearningCount = $linkedCards->where('state', 'relearning')->count();
        $dueBacklog = $linkedCards->filter(fn (Flashcard $c) => $c->state === 'new' || ($c->due_at && $c->due_at->lte($now)))->count();

        $recentReviews = $totalCards > 0
            ? $user->flashcardReviews()
                ->where('is_scheduled', true)
                ->whereIn('flashcard_id', $linkedCards->pluck('id'))
                ->where('reviewed_at', '>=', $now->startOfDay()->subDays(29))
                ->get()
            : collect();

        $recentRecallPercent = $recentReviews->count() >= LearningAnalyticsService::MIN_REVIEWS_FOR_RATE
            ? round(($recentReviews->whereIn('rating', ['good', 'easy'])->count() / $recentReviews->count()) * 100, 1)
            : null;

        // Remaining available preparation time before task.due_date using existing AvailabilityService
        $availablePrepMinutes = 0;
        $daysUntilExam = null;
        if ($task->due_date) {
            $due = CarbonImmutable::parse($task->due_date->toDateString())->startOfDay();
            $today = $now->startOfDay();
            $daysUntilExam = (int) $today->diffInDays($due, false);
            if ($daysUntilExam >= 0) {
                $end = $due->lt($today->addDays(30)) ? $due : $today->addDays(30);
                $windows = $this->availabilityService->windowsForPeriod($user, $today, $end, true, $now);
                $prefs = $this->availabilityService->preferencesFor($user);
                foreach ($windows as $dayWindows) {
                    $grossDay = $this->availabilityService->totalMinutes($dayWindows);
                    $availablePrepMinutes += $this->availabilityService->usableDailyMinutes($grossDay, $prefs);
                }
            }
        }

        // Plain-language warnings (no grade predictions)
        $warnings = [];
        if ($totalTopics === 0) {
            $warnings[] = 'No examination coverage topics defined yet.';
        } elseif ($reviewedTopics < $totalTopics) {
            $unreviewed = $totalTopics - $reviewedTopics;
            $warnings[] = "{$unreviewed} of {$totalTopics} topic(s) have not been marked reviewed.";
        }
        if ($totalCards === 0) {
            $warnings[] = 'No active flashcards are linked to this exam yet.';
        }
        if ($relearningCount > 0) {
            $warnings[] = "{$relearningCount} linked flashcard(s) are currently in relearning.";
        }
        if ($dueBacklog > 0) {
            $warnings[] = "{$dueBacklog} linked flashcard(s) are due or unreviewed.";
        }
        if ($daysUntilExam !== null && $daysUntilExam >= 0 && $availablePrepMinutes === 0) {
            $warnings[] = 'No configured study availability before this exam deadline.';
        }
        if ($recentRecallPercent === null && $totalCards > 0) {
            $warnings[] = 'Insufficient scheduled review history (at least 3 reviews needed for recall rate).';
        }

        $topicMasteryMap = ($topics->pluck('subject_topic_id')->filter()->isNotEmpty() && $task->subject_id)
            ? ($this->masteryService ?? new TopicMasteryService)->evaluateAllForUser($user, $task->subject_id, true, $now)
            : [];

        return [
            'id' => $prep?->id,
            'task' => [
                'id' => $task->id,
                'title' => $task->title,
                'due_date' => $task->due_date?->toDateString(),
                'days_until_due' => $daysUntilExam,
                'status' => $task->status,
                'progress' => (int) $task->progress,
                'estimated_hours' => $task->estimated_hours !== null ? (float) $task->estimated_hours : null,
                'subject' => $task->subject ? [
                    'id' => $task->subject->id,
                    'name' => $task->subject->name,
                    'code' => $task->subject->code,
                    'color' => $task->subject->color,
                    'is_archived' => $task->subject->isArchived(),
                ] : null,
            ],
            'notes' => $prep?->notes,
            'target_recall_percent' => $prep?->target_recall_percent ?? 80,
            'linked_card_ids' => $directCardIds,
            'topics' => $topics->map(fn ($t) => [
                'id' => $t->id,
                'title' => $t->title,
                'description' => $t->description,
                'is_reviewed' => (bool) $t->is_reviewed,
                'reviewed_at' => $t->reviewed_at?->toIso8601String(),
                'reviewer_id' => $t->reviewer_id,
                'deck_id' => $t->deck_id,
                'subject_topic_id' => $t->subject_topic_id,
                'subject_topic' => $t->subjectTopic ? [
                    'id' => $t->subjectTopic->id,
                    'name' => $t->subjectTopic->name,
                    'is_archived' => $t->subjectTopic->isArchived(),
                    'mastery' => $topicMasteryMap[$t->subjectTopic->id] ?? null,
                ] : null,
                'reviewer' => $t->reviewer ? [
                    'id' => $t->reviewer->id,
                    'title' => $t->reviewer->title,
                    'topic' => $t->reviewer->topic,
                    'confidence_level' => $t->reviewer->confidence_level,
                ] : null,
                'deck' => $t->deck ? [
                    'id' => $t->deck->id,
                    'name' => $t->deck->name,
                    'is_archived' => $t->deck->isArchived(),
                ] : null,
            ])->values()->all(),
            'indicators' => [
                'total_topics' => $totalTopics,
                'reviewed_topics' => $reviewedTopics,
                'coverage_reviewed_percent' => $coveragePercent,
                'linked_active_cards' => $totalCards,
                'reviewed_cards' => $reviewedCards,
                'flashcard_coverage_percent' => $flashcardCoverage,
                'due_backlog' => $dueBacklog,
                'relearning_count' => $relearningCount,
                'recent_reviews_count' => $recentReviews->count(),
                'recent_recall_success_percent' => $recentRecallPercent,
                'available_prep_minutes' => $availablePrepMinutes,
            ],
            'warnings' => $warnings,
        ];
    }
}
