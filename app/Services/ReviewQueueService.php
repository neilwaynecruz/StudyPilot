<?php

namespace App\Services;

use App\Models\ExamPreparation;
use App\Models\Flashcard;
use App\Models\FlashcardReview;
use App\Models\SubjectTopic;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class ReviewQueueService
{
    public function __construct(
        private readonly AvailabilityService $availabilityService,
        private readonly SubjectTopicService $topicService,
    ) {}

    /**
     * Build the deterministic daily review queue strictly excluding archived subjects, decks, and cards.
     *
     * @return array<string, mixed>
     */
    public function build(
        User $user,
        ?int $deckId = null,
        ?int $subjectId = null,
        ?int $examPreparationId = null,
        string $mode = 'scheduled',
        ?CarbonImmutable $now = null,
        ?int $topicId = null,
    ): array {
        $now ??= CarbonImmutable::now();
        $todayStart = $now->startOfDay();
        $prefs = $this->availabilityService->preferencesFor($user);

        $newLimit = (int) $prefs->daily_new_cards_limit;
        $reviewLimit = (int) $prefs->daily_review_limit;
        $minutesPerCard = max(1, (int) $prefs->estimated_minutes_per_card);

        $query = $user->flashcards()
            ->with(['deck.subject:id,name,code,color,archived_at', 'reviewer:id,topic,confidence_level'])
            ->active()
            ->whereHas('deck', fn ($q) => $q->active()->whereHas('subject', fn ($sq) => $sq->active()));

        if ($deckId) {
            $query->where('deck_id', $deckId);
        }
        if ($subjectId) {
            $query->whereHas('deck', fn ($q) => $q->where('subject_id', $subjectId));
        }

        if ($topicId) {
            $topic = SubjectTopic::query()->where('user_id', $user->id)->find($topicId);
            if ($topic) {
                $topicScopeIds = array_merge([$topic->id], $this->topicService->descendantIds($topic));
                $query->where(fn ($q) => $q
                    ->whereHas('subjectTopics', fn ($tq) => $tq->whereIn('subject_topics.id', $topicScopeIds))
                    ->orWhereHas('deck.subjectTopics', fn ($dtq) => $dtq->whereIn('subject_topics.id', $topicScopeIds)));
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if ($examPreparationId) {
            $prep = ExamPreparation::query()
                ->with(['topics', 'flashcards:id'])
                ->where('user_id', $user->id)
                ->find($examPreparationId);

            if ($prep) {
                $linkedDeckIds = $prep->topics->pluck('deck_id')->filter()->unique()->all();
                $linkedCardIds = $prep->flashcards->pluck('id')->all();

                $query->where(function ($q) use ($linkedDeckIds, $linkedCardIds): void {
                    if ($linkedDeckIds !== []) {
                        $q->orWhereIn('deck_id', $linkedDeckIds);
                    }
                    if ($linkedCardIds !== []) {
                        $q->orWhereIn('id', $linkedCardIds);
                    }
                    if ($linkedDeckIds === [] && $linkedCardIds === []) {
                        $q->whereRaw('1 = 0');
                    }
                });
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        /** @var Collection<int, Flashcard> $cards */
        $cards = $query->get();

        // Free and exam practice return matching active cards without enforcing due-date filtering
        if ($mode !== 'scheduled') {
            $ordered = $cards->sortBy([
                fn (Flashcard $c) => $c->state === 'relearning' ? 0 : ($c->state === 'learning' ? 1 : ($c->state === 'new' ? 2 : 3)),
                fn (Flashcard $c) => -$c->lapse_count,
                fn (Flashcard $c) => $c->id,
            ])->values();

            return [
                'mode' => $mode,
                'cards' => $ordered->map(fn (Flashcard $c) => $this->formatQueueCard($c, $now, 'Selected for practice'))->values()->all(),
                'counts' => [
                    'total_eligible' => $ordered->count(),
                    'total_due' => $ordered->count(),
                    'overdue' => 0,
                    'due_learning' => $ordered->whereIn('state', ['learning', 'relearning'])->count(),
                    'due_review' => $ordered->where('state', 'review')->count(),
                    'new_available' => $ordered->where('state', 'new')->count(),
                    'new_included' => 0,
                    'included_today' => $ordered->count(),
                    'remaining_backlog' => 0,
                    'estimated_minutes' => $ordered->count() * $minutesPerCard,
                ],
                'limits' => [
                    'daily_new_cards_limit' => $newLimit,
                    'daily_review_limit' => $reviewLimit,
                    'estimated_minutes_per_card' => $minutesPerCard,
                    'new_reviewed_today' => 0,
                    'new_remaining_quota' => $newLimit,
                ],
            ];
        }

        // Count how many new cards already graduated/started today (first scheduled review today)
        $newReviewedToday = FlashcardReview::query()
            ->where('user_id', $user->id)
            ->where('is_scheduled', true)
            ->where('prev_state', 'new')
            ->where('reviewed_at', '>=', $todayStart)
            ->distinct('flashcard_id')
            ->count('flashcard_id');

        $newQuota = max(0, $newLimit - $newReviewedToday);

        // Separate into deterministic buckets:
        // 1. Due learning & relearning (due_at <= now)
        // 2. Overdue review (due_at < todayStart)
        // 3. Due review today (todayStart <= due_at <= now)
        // 4. New cards (capped by daily new quota)
        $dueLearning = $cards
            ->filter(fn (Flashcard $c) => in_array($c->state, ['learning', 'relearning'], true) && $c->due_at && $c->due_at->lte($now))
            ->sortBy([
                fn (Flashcard $c) => $c->state === 'relearning' ? 0 : 1,
                fn (Flashcard $c) => $c->due_at->timestamp,
                fn (Flashcard $c) => -$c->lapse_count,
                fn (Flashcard $c) => $c->id,
            ]);

        $overdueReview = $cards
            ->filter(fn (Flashcard $c) => $c->state === 'review' && $c->due_at && $c->due_at->lt($todayStart))
            ->sortBy([
                fn (Flashcard $c) => $c->due_at->timestamp,
                fn (Flashcard $c) => -$c->lapse_count,
                fn (Flashcard $c) => $c->id,
            ]);

        $dueReview = $cards
            ->filter(fn (Flashcard $c) => $c->state === 'review' && $c->due_at && $c->due_at->gte($todayStart) && $c->due_at->lte($now))
            ->sortBy([
                fn (Flashcard $c) => $c->due_at->timestamp,
                fn (Flashcard $c) => -$c->lapse_count,
                fn (Flashcard $c) => $c->id,
            ]);

        $newCards = $cards
            ->filter(fn (Flashcard $c) => $c->state === 'new')
            ->sortBy('id');

        $newIncluded = $newCards->take($newQuota);
        $totalDueReviews = $dueLearning->count() + $overdueReview->count() + $dueReview->count();

        // Due/relearning/overdue always take precedence over new cards
        $reviewTargetRemaining = max(0, $reviewLimit);
        $orderedDue = $dueLearning
            ->concat($overdueReview)
            ->concat($dueReview)
            ->values();

        $selectedDue = $orderedDue->take($reviewTargetRemaining);
        $slotsLeftForNew = max(0, $reviewLimit - $selectedDue->count());
        $selectedNew = $newIncluded->take($slotsLeftForNew);

        $queue = $selectedDue
            ->map(function (Flashcard $c) use ($now, $todayStart): array {
                $reason = match (true) {
                    $c->state === 'relearning' => 'Practice this card again to help it stick.',
                    $c->state === 'learning' => 'Learning step due now.',
                    $c->due_at && $c->due_at->lt($todayStart) => 'Overdue review (due '.$c->due_at->toDateString().').',
                    default => 'Scheduled review due today.',
                };

                return $this->formatQueueCard($c, $now, $reason);
            })
            ->concat(
                $selectedNew->map(fn (Flashcard $c) => $this->formatQueueCard($c, $now, 'New card within your daily new-card limit.'))
            )
            ->values();

        $backlog = max(0, $totalDueReviews - $selectedDue->count());

        return [
            'mode' => 'scheduled',
            'cards' => $queue->all(),
            'counts' => [
                'total_eligible' => $cards->count(),
                'total_due' => $totalDueReviews + $newIncluded->count(),
                'overdue' => $overdueReview->count(),
                'due_learning' => $dueLearning->count(),
                'due_review' => $dueReview->count(),
                'new_available' => $newCards->count(),
                'new_included' => $selectedNew->count(),
                'included_today' => $queue->count(),
                'remaining_backlog' => $backlog,
                'estimated_minutes' => $queue->count() * $minutesPerCard,
            ],
            'limits' => [
                'daily_new_cards_limit' => $newLimit,
                'daily_review_limit' => $reviewLimit,
                'estimated_minutes_per_card' => $minutesPerCard,
                'new_reviewed_today' => $newReviewedToday,
                'new_remaining_quota' => $newQuota,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function formatQueueCard(Flashcard $c, CarbonImmutable $now, ?string $reason = null): array
    {
        return [
            'id' => $c->id,
            'deck_id' => $c->deck_id,
            'reviewer_id' => $c->reviewer_id,
            'front' => $c->front,
            'back' => $c->back,
            'hint' => $c->hint,
            'topic' => $c->topic,
            'notes' => $c->notes,
            'tags' => $c->tags ?? [],
            'state' => $c->state,
            'interval_days' => (int) $c->interval_days,
            'learning_step' => (int) $c->learning_step,
            'repetition_count' => (int) $c->repetition_count,
            'lapse_count' => (int) $c->lapse_count,
            'due_at' => $c->due_at?->toIso8601String(),
            'due_date' => $c->due_at?->toDateString(),
            'is_overdue' => $c->state === 'review' && $c->due_at && $c->due_at->lt($now->startOfDay()),
            'last_reviewed_at' => $c->last_reviewed_at?->toIso8601String(),
            'version' => (int) $c->version,
            'reason' => $reason,
            'deck' => $c->deck ? [
                'id' => $c->deck->id,
                'name' => $c->deck->name,
                'subject_id' => $c->deck->subject_id,
                'subject' => $c->deck->subject ? [
                    'id' => $c->deck->subject->id,
                    'name' => $c->deck->subject->name,
                    'code' => $c->deck->subject->code,
                    'color' => $c->deck->subject->color,
                ] : null,
            ] : null,
            'reviewer' => $c->reviewer ? [
                'id' => $c->reviewer->id,
                'topic' => $c->reviewer->topic,
                'confidence_level' => $c->reviewer->confidence_level,
            ] : null,
        ];
    }
}
