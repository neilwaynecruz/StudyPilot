<?php

namespace App\Services;

use App\Models\ExamPreparation;
use App\Models\Flashcard;
use App\Models\FlashcardReview;
use App\Models\SubjectTopic;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class ReviewQueueService
{
    public function __construct(
        private readonly AvailabilityService $availabilityService,
        private readonly SubjectTopicService $topicService,
    ) {}

    /**
     * Build the deterministic daily review queue strictly excluding archived subjects, decks, and cards.
     *
     * @suppress PHP6613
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
        bool $includeCards = true,
    ): array {
        $now ??= CarbonImmutable::now();
        $todayStart = $now->startOfDay();
        $prefs = $this->availabilityService->preferencesFor($user);

        $newLimit = (int) $prefs->daily_new_cards_limit;
        $reviewLimit = (int) $prefs->daily_review_limit;
        $minutesPerCard = max(1, (int) $prefs->estimated_minutes_per_card);

        /** @var Builder<Flashcard> $query */
        $query = $user->flashcards()->getQuery();
        $query->join('flashcard_decks', 'flashcard_decks.id', '=', 'flashcards.deck_id')
            ->join('subjects', 'subjects.id', '=', 'flashcard_decks.subject_id')
            ->whereNull('flashcards.archived_at')
            ->whereNull('flashcard_decks.archived_at')
            ->whereNull('subjects.archived_at');

        if ($deckId) {
            $query->where('deck_id', $deckId);
        }
        if ($subjectId) {
            $query->where('flashcard_decks.subject_id', $subjectId);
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
                        $q->orWhereIn('flashcards.id', $linkedCardIds);
                    }
                    if ($linkedDeckIds === [] && $linkedCardIds === []) {
                        $q->whereRaw('1 = 0');
                    }
                });
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        // Free and exam practice return matching active cards without enforcing due-date filtering
        if ($mode !== 'scheduled') {
            $ordered = $this->loadCards($query)->sortBy(fn (Flashcard $c) => [
                match ($c->state) {
                    'relearning' => 0, 'learning' => 1, 'new' => 2, default => 3
                },
                -$c->lapse_count,
                $c->id,
            ])->values();

            return [
                'mode' => $mode,
                'cards' => $includeCards
                    ? $ordered->map(fn (Flashcard $c) => $this->formatQueueCard($c, $now, 'Selected for practice'))->all()
                    : [],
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

        /** @var Collection<int, Flashcard> $cards */
        $cards = (clone $query)->get(['flashcards.id', 'state', 'due_at', 'lapse_count']);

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
            ->sortBy(fn (Flashcard $c) => [
                $c->state === 'relearning' ? 0 : 1,
                $c->due_at->timestamp,
                -$c->lapse_count,
                $c->id,
            ]);

        $overdueReview = $cards
            ->filter(fn (Flashcard $c) => $c->state === 'review' && $c->due_at && $c->due_at->lt($todayStart))
            ->sortBy(fn (Flashcard $c) => [
                $c->due_at->timestamp,
                -$c->lapse_count,
                $c->id,
            ]);

        $dueReview = $cards
            ->filter(fn (Flashcard $c) => $c->state === 'review' && $c->due_at && $c->due_at->gte($todayStart) && $c->due_at->lte($now))
            ->sortBy(fn (Flashcard $c) => [
                $c->due_at->timestamp,
                -$c->lapse_count,
                $c->id,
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

        $selected = $selectedDue->concat($selectedNew);
        $queue = [];
        if ($includeCards && $selected->isNotEmpty()) {
            $query->whereIntegerInRaw('flashcards.id', $selected->modelKeys());
            $details = $this->loadCards($query)->keyBy('id');
            $queue = $selected->map(function (Flashcard $c) use ($details, $now, $todayStart): ?array {
                $reason = match (true) {
                    $c->state === 'new' => 'New card within your daily new-card limit.',
                    $c->state === 'relearning' => 'Practice this card again to help it stick.',
                    $c->state === 'learning' => 'Learning step due now.',
                    $c->due_at && $c->due_at->lt($todayStart) => 'Overdue review (due '.$c->due_at->toDateString().').',
                    default => 'Scheduled review due today.',
                };

                $card = $details->get($c->id);

                return $card ? $this->formatQueueCard($card, $now, $reason) : null;
            })->filter()->values()->all();
        }

        $backlog = max(0, $totalDueReviews - $selectedDue->count());

        return [
            'mode' => 'scheduled',
            'cards' => $queue,
            'counts' => [
                'total_eligible' => $cards->count(),
                'total_due' => $totalDueReviews + $newIncluded->count(),
                'overdue' => $overdueReview->count(),
                'due_learning' => $dueLearning->count(),
                'due_review' => $dueReview->count(),
                'new_available' => $newCards->count(),
                'new_included' => $selectedNew->count(),
                'included_today' => $selected->count(),
                'remaining_backlog' => $backlog,
                'estimated_minutes' => $selected->count() * $minutesPerCard,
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
     * @param  Builder<Flashcard>  $query
     * @return Collection<int, Flashcard>
     */
    private function loadCards(Builder $query): Collection
    {
        $query->leftJoin('reviewers', 'reviewers.id', '=', 'flashcards.reviewer_id');

        return $query->get([
            'flashcards.*', 'flashcard_decks.name as deck_name',
            'subjects.id as subject_id', 'subjects.name as subject_name',
            'subjects.code as subject_code', 'subjects.color as subject_color',
            'reviewers.id as linked_reviewer_id', 'reviewers.topic as reviewer_topic',
            'reviewers.confidence_level as reviewer_confidence',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatQueueCard(Flashcard $c, CarbonImmutable $now, string $reason): array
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
            'deck' => [
                'id' => $c->deck_id,
                'name' => $c->deck_name,
                'subject_id' => $c->subject_id,
                'subject' => [
                    'id' => $c->subject_id,
                    'name' => $c->subject_name,
                    'code' => $c->subject_code,
                    'color' => $c->subject_color,
                ],
            ],
            'reviewer' => $c->linked_reviewer_id ? [
                'id' => $c->linked_reviewer_id,
                'topic' => $c->reviewer_topic,
                'confidence_level' => $c->reviewer_confidence,
            ] : null,
        ];
    }
}
