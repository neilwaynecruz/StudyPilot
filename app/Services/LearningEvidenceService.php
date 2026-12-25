<?php

namespace App\Services;

use App\Models\Flashcard;
use App\Models\FlashcardReview;
use App\Models\LearningEvidenceEvent;
use App\Models\SubjectTopic;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Normalizes demonstrated learning activity into idempotent topic-level evidence events.
 * Strictly ignores passive activity (card creation, reviewer views/downloads, raw study minutes).
 */
final class LearningEvidenceService
{
    /** @var array<string, float> */
    public const RATING_SCORES = [
        'again' => 0.000,
        'hard' => 0.450,
        'good' => 0.850,
        'easy' => 1.000,
    ];

    /**
     * Record normalized evidence for a flashcard review across all linked active topics.
     *
     * @return array<int, int> Affected subject_topic IDs
     */
    public function recordFlashcardReview(FlashcardReview $review, Flashcard $card, ?string $sessionMode = null): array
    {
        if (! isset(self::RATING_SCORES[$review->rating])) {
            return [];
        }

        $relations = ['deck:id,subject_id', 'subjectTopics:id,subject_id,archived_at'];
        if ($card->reviewer_id !== null) {
            $relations[] = 'reviewer:id,confidence_level';
        }
        $card->loadMissing($relations);

        $subjectId = $card->deck?->subject_id;
        if (! $subjectId) {
            return [];
        }

        // Direct card topics take precedence; only query deck-level topics if card has no direct topic links
        $topicIds = $card->subjectTopics
            ->whereNull('archived_at')
            ->where('subject_id', $subjectId)
            ->pluck('id')
            ->all();

        if ($topicIds === []) {
            $card->loadMissing('deck.subjectTopics:id,subject_id,archived_at');
            $topicIds = ($card->deck?->subjectTopics ?? collect())
                ->whereNull('archived_at')
                ->where('subject_id', $subjectId)
                ->pluck('id')
                ->all();
        }

        $topicIds = array_values(array_unique(array_map('intval', $topicIds)));
        if ($topicIds === []) {
            return [];
        }

        if ($sessionMode === null) {
            $review->loadMissing('reviewSession:id,mode');
            $sessionMode = $review->reviewSession?->mode;
        }
        $mode = $sessionMode ?? ($review->is_scheduled ? 'scheduled' : 'free');
        $sourceType = match ($mode) {
            'scheduled' => LearningEvidenceEvent::SOURCE_FLASHCARD_SCHEDULED,
            'exam' => LearningEvidenceEvent::SOURCE_FLASHCARD_EXAM,
            default => LearningEvidenceEvent::SOURCE_FLASHCARD_FREE,
        };

        $score = self::RATING_SCORES[$review->rating];
        $isPositive = in_array($review->rating, ['good', 'easy'], true);
        $now = now();
        $occurredAt = $review->reviewed_at ?? $now;

        $rows = [];
        foreach ($topicIds as $topicId) {
            $rows[] = [
                'user_id' => $review->user_id,
                'subject_id' => $subjectId,
                'subject_topic_id' => $topicId,
                'source_module' => 'flashcard',
                'source_type' => $sourceType,
                'source_id' => $review->id,
                'result_score' => $score,
                'is_positive' => $isPositive,
                'is_scheduled' => (bool) $review->is_scheduled,
                'rating' => $review->rating,
                'self_confidence' => $card->reviewer?->confidence_level,
                'occurred_at' => $occurredAt,
                'metadata' => json_encode([
                    'flashcard_id' => $card->id,
                    'review_session_id' => $review->review_session_id,
                    'prev_state' => $review->prev_state,
                    'next_state' => $review->next_state,
                    'next_interval_days' => (int) $review->next_interval_days,
                ]),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('learning_evidence_events')->insertOrIgnore($rows);

        return $topicIds;
    }

    /**
     * Record a normalized practice assessment answer (extensible slot for future quiz/assessment module).
     */
    public function recordAssessmentAnswer(
        int $userId,
        int $subjectId,
        int $topicId,
        int $answerId,
        bool $isCorrect,
        ?CarbonImmutable $occurredAt = null,
        ?string $selfConfidence = null,
        array $metadata = [],
    ): bool {
        $now = now();

        $inserted = DB::table('learning_evidence_events')->insertOrIgnore([[
            'user_id' => $userId,
            'subject_id' => $subjectId,
            'subject_topic_id' => $topicId,
            'source_module' => 'assessment',
            'source_type' => LearningEvidenceEvent::SOURCE_ASSESSMENT_ANSWER,
            'source_id' => $answerId,
            'result_score' => $isCorrect ? 1.000 : 0.000,
            'is_positive' => $isCorrect,
            'is_scheduled' => true,
            'rating' => $isCorrect ? 'correct' : 'incorrect',
            'self_confidence' => $selfConfidence,
            'occurred_at' => $occurredAt ?? $now,
            'metadata' => json_encode($metadata),
            'created_at' => $now,
            'updated_at' => $now,
        ]]);

        return $inserted > 0;
    }

    /**
     * Idempotently backfill recent flashcard reviews for resources newly linked to a topic.
     */
    public function backfillForTopic(SubjectTopic $topic, int $days = 90): int
    {
        $cutoff = CarbonImmutable::now()->subDays($days);

        $directCardIds = $topic->flashcards()->pluck('flashcards.id')->all();
        $deckIds = $topic->flashcardDecks()->pluck('flashcard_decks.id')->all();

        $deckCardIds = $deckIds !== []
            ? Flashcard::query()
                ->where('user_id', $topic->user_id)
                ->whereIn('deck_id', $deckIds)
                ->pluck('id')
                ->all()
            : [];

        $cardIds = array_values(array_unique(array_merge($directCardIds, $deckCardIds)));
        if ($cardIds === []) {
            return 0;
        }

        $reviews = FlashcardReview::query()
            ->with(['flashcard.reviewer:id,confidence_level', 'reviewSession:id,mode'])
            ->where('user_id', $topic->user_id)
            ->whereIn('flashcard_id', $cardIds)
            ->where('reviewed_at', '>=', $cutoff)
            ->orderBy('reviewed_at')
            ->get();

        if ($reviews->isEmpty()) {
            return 0;
        }

        $now = now();
        $rows = [];
        foreach ($reviews as $review) {
            if (! isset(self::RATING_SCORES[$review->rating])) {
                continue;
            }
            $mode = $review->reviewSession?->mode ?? ($review->is_scheduled ? 'scheduled' : 'free');
            $sourceType = match ($mode) {
                'scheduled' => LearningEvidenceEvent::SOURCE_FLASHCARD_SCHEDULED,
                'exam' => LearningEvidenceEvent::SOURCE_FLASHCARD_EXAM,
                default => LearningEvidenceEvent::SOURCE_FLASHCARD_FREE,
            };

            $rows[] = [
                'user_id' => $topic->user_id,
                'subject_id' => $topic->subject_id,
                'subject_topic_id' => $topic->id,
                'source_module' => 'flashcard',
                'source_type' => $sourceType,
                'source_id' => $review->id,
                'result_score' => self::RATING_SCORES[$review->rating],
                'is_positive' => in_array($review->rating, ['good', 'easy'], true),
                'is_scheduled' => (bool) $review->is_scheduled,
                'rating' => $review->rating,
                'self_confidence' => $review->flashcard?->reviewer?->confidence_level,
                'occurred_at' => $review->reviewed_at ?? $now,
                'metadata' => json_encode([
                    'flashcard_id' => $review->flashcard_id,
                    'review_session_id' => $review->review_session_id,
                    'prev_state' => $review->prev_state,
                    'next_state' => $review->next_state,
                    'next_interval_days' => (int) $review->next_interval_days,
                ]),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows === []) {
            return 0;
        }

        return DB::table('learning_evidence_events')->insertOrIgnore($rows);
    }
}
