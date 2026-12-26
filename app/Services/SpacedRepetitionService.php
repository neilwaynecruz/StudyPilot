<?php

namespace App\Services;

use App\Models\Flashcard;
use App\Models\FlashcardReview;
use App\Models\FlashcardReviewSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Deterministic, versioned interval-based spaced repetition engine (interval-v1).
 * Not an SM-2 or FSRS claim: uses documented minute learning steps and a fixed day ladder.
 */
final class SpacedRepetitionService
{
    public const ALGORITHM_VERSION = 'interval-v1';

    public function __construct(
        private readonly ?LearningEvidenceService $evidenceService = null,
        private readonly ?TopicMasteryService $masteryService = null,
    ) {}

    /** @var array<int, int> */
    public const LEARNING_STEPS_MINUTES = [1, 10];

    /** @var array<int, int> */
    public const INTERVAL_LADDER_DAYS = [1, 3, 7, 14, 30, 60, 90];

    public const MIN_INTERVAL_DAYS = 1;

    public const MAX_INTERVAL_DAYS = 90;

    /**
     * Pure calculation returning the next scheduling state for a card and rating.
     *
     * @return array{
     *   state: string,
     *   interval_days: int,
     *   learning_step: int,
     *   repetition_count: int,
     *   lapse_count: int,
     *   due_at: CarbonImmutable,
     *   is_intraday: bool,
     *   summary: string
     * }
     */
    public function calculate(Flashcard $card, string $rating, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $today = $now->startOfDay();
        $state = $card->state ?: 'new';
        $step = (int) $card->learning_step;
        $currentDays = max(0, (int) $card->interval_days);
        $reps = (int) $card->repetition_count;
        $lapses = (int) $card->lapse_count;

        if ($state === 'new') {
            return match ($rating) {
                'again' => $this->intraday('learning', 0, $reps + 1, $lapses, $now->addMinute(), 'Reset to 1 minute learning step.'),
                'hard' => $this->intraday('learning', 0, $reps + 1, $lapses, $now->addMinutes(5), 'Scheduled in 5 minutes for cautious recall.'),
                'good' => $this->intraday('learning', 1, $reps + 1, $lapses, $now->addMinutes(10), 'Advanced to 10 minute learning step.'),
                'easy' => $this->daily('review', 3, $reps + 1, $lapses, $today, 'Graduated immediately to 3 days.'),
                default => throw new \InvalidArgumentException("Unsupported rating: {$rating}"),
            };
        }

        if ($state === 'learning') {
            return match ($rating) {
                'again' => $this->intraday('learning', 0, $reps + 1, $lapses, $now->addMinute(), 'Returned to 1 minute learning step.'),
                'hard' => $this->intraday(
                    'learning',
                    $step,
                    $reps + 1,
                    $lapses,
                    $now->addMinutes($step === 0 ? 5 : 10),
                    'Retained current learning step.'
                ),
                'good' => $step < 1
                    ? $this->intraday('learning', 1, $reps + 1, $lapses, $now->addMinutes(10), 'Advanced to 10 minute learning step.')
                    : $this->daily('review', 1, $reps + 1, $lapses, $today, 'Graduated to 1 day review interval.'),
                'easy' => $this->daily('review', 3, $reps + 1, $lapses, $today, 'Graduated early to 3 days.'),
                default => throw new \InvalidArgumentException("Unsupported rating: {$rating}"),
            };
        }

        if ($state === 'relearning') {
            return match ($rating) {
                'again' => $this->intraday('relearning', 0, $reps + 1, $lapses, $now->addMinute(), 'Try this card again in 1 minute.'),
                'hard' => $this->intraday('relearning', $step, $reps + 1, $lapses, $now->addMinutes(5), 'Try this card again in 5 minutes.'),
                'good' => $this->daily('review', 1, $reps + 1, $lapses, $today, 'Re-graduated to 1 day review interval.'),
                'easy' => $this->daily('review', 3, $reps + 1, $lapses, $today, 'Re-graduated to 3 day review interval.'),
                default => throw new \InvalidArgumentException("Unsupported rating: {$rating}"),
            };
        }

        // Graduated 'review' state
        return match ($rating) {
            'again' => $this->intraday('relearning', 0, $reps + 1, $lapses + 1, $now->addMinute(), 'Try this card again in 1 minute.'),
            'hard' => $this->daily(
                'review',
                $this->clampDays(max(1, (int) round(max(1, $currentDays) * 1.2))),
                $reps + 1,
                $lapses,
                $today,
                'Conservative review interval increase.'
            ),
            'good' => $this->daily(
                'review',
                $this->nextLadderDays($currentDays, 1),
                $reps + 1,
                $lapses,
                $today,
                'Advanced along the review ladder.'
            ),
            'easy' => $this->daily(
                'review',
                $this->nextLadderDays($currentDays, 2),
                $reps + 1,
                $lapses,
                $today,
                'Jumped ahead on the review ladder.'
            ),
            default => throw new \InvalidArgumentException("Unsupported rating: {$rating}"),
        };
    }

    /**
     * Transactionally record a review with row-locking, idempotency, and optimistic version check.
     *
     * @return array{review: FlashcardReview, card: Flashcard, duplicate: bool, summary: string}
     */
    public function submitReview(
        User $user,
        FlashcardReviewSession|int $session,
        int $flashcardId,
        string $rating,
        string $idempotencyKey,
        ?int $expectedVersion = null,
        ?CarbonImmutable $now = null,
    ): array {
        $now ??= CarbonImmutable::now();
        $sessionId = $session instanceof FlashcardReviewSession ? $session->id : $session;

        return DB::transaction(function () use ($user, $sessionId, $flashcardId, $rating, $idempotencyKey, $expectedVersion, $now): array {
            $session = $user->flashcardReviewSessions()->lockForUpdate()->findOrFail($sessionId);
            abort_unless($session->status === 'active', 422, 'This review session is no longer active.');

            $existing = FlashcardReview::query()
                ->where('user_id', $user->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                abort_if($existing->review_session_id !== $session->id || $existing->flashcard_id !== $flashcardId, 409, 'This rating belongs to another review. Reload the session and try again.');

                $card = Flashcard::query()->where('user_id', $user->id)->findOrFail($existing->flashcard_id);

                return [
                    'review' => $existing,
                    'card' => $card,
                    'duplicate' => true,
                    'summary' => 'Submission already recorded.',
                ];
            }

            /** @var Flashcard $card */
            $card = Flashcard::query()
                ->with('deck:id,subject_id,archived_at', 'deck.subject:id,archived_at')
                ->where('user_id', $user->id)
                ->whereKey($flashcardId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($card->isArchived() || $card->deck?->isArchived() || $card->deck?->subject?->isArchived()) {
                abort(422, 'Archived cards, decks, or subjects cannot be reviewed.');
            }

            $isScheduled = $session->mode === 'scheduled';

            if ($isScheduled && $expectedVersion !== null && (int) $card->version !== $expectedVersion) {
                abort(409, 'This card was updated in another session or tab. Reload the queue before rating again.');
            }

            $prevState = $card->state;
            $prevInterval = (int) $card->interval_days;
            $prevDue = $card->due_at;

            if ($isScheduled) {
                $next = $this->calculate($card, $rating, $now);

                $card->update([
                    'state' => $next['state'],
                    'interval_days' => $next['interval_days'],
                    'learning_step' => $next['learning_step'],
                    'repetition_count' => $next['repetition_count'],
                    'lapse_count' => $next['lapse_count'],
                    'due_at' => $next['due_at'],
                    'last_reviewed_at' => $now,
                    'version' => ((int) $card->version) + 1,
                ]);

                $nextState = $next['state'];
                $nextInterval = $next['interval_days'];
                $nextDue = $next['due_at'];
                $summary = $next['summary'];
            } else {
                // Free and exam practice log history without altering spaced repetition schedule
                $nextState = $prevState;
                $nextInterval = $prevInterval;
                $nextDue = $prevDue;
                $summary = 'Recorded as practice — scheduled review date unchanged.';
            }

            $review = FlashcardReview::create([
                'user_id' => $user->id,
                'flashcard_id' => $card->id,
                'review_session_id' => $session->id,
                'idempotency_key' => $idempotencyKey,
                'is_scheduled' => $isScheduled,
                'rating' => $rating,
                'prev_state' => $prevState,
                'next_state' => $nextState,
                'prev_interval_days' => $prevInterval,
                'next_interval_days' => $nextInterval,
                'prev_due_at' => $prevDue,
                'next_due_at' => $nextDue,
                'reviewed_at' => $now,
                'algorithm_version' => self::ALGORITHM_VERSION,
            ]);

            $session->increment('cards_reviewed');

            // Record normalized learning evidence and update today's versioned mastery snapshot
            $evidenceService = $this->evidenceService ?? new LearningEvidenceService;
            $affectedTopicIds = $evidenceService->recordFlashcardReview($review, $card, $session->mode);
            if ($affectedTopicIds !== []) {
                $masteryService = $this->masteryService ?? new TopicMasteryService;
                $masteryService->captureSnapshotsForTopics($user, $affectedTopicIds, $now, $card->deck?->subject_id);
            }

            return [
                'review' => $review,
                'card' => $card,
                'duplicate' => false,
                'summary' => $summary,
            ];
        }, attempts: 3);
    }

    private function intraday(
        string $state,
        int $step,
        int $reps,
        int $lapses,
        CarbonImmutable $dueAt,
        string $summary
    ): array {
        return [
            'state' => $state,
            'interval_days' => 0,
            'learning_step' => $step,
            'repetition_count' => $reps,
            'lapse_count' => $lapses,
            'due_at' => $dueAt,
            'is_intraday' => true,
            'summary' => $summary,
        ];
    }

    private function daily(
        string $state,
        int $days,
        int $reps,
        int $lapses,
        CarbonImmutable $today,
        string $summary
    ): array {
        $days = $this->clampDays($days);

        return [
            'state' => $state,
            'interval_days' => $days,
            'learning_step' => 0,
            'repetition_count' => $reps,
            'lapse_count' => $lapses,
            'due_at' => $today->addDays($days),
            'is_intraday' => false,
            'summary' => $summary,
        ];
    }

    private function nextLadderDays(int $currentDays, int $jumps): int
    {
        $idx = 0;
        foreach (self::INTERVAL_LADDER_DAYS as $i => $d) {
            if ($d <= $currentDays) {
                $idx = $i;
            }
        }

        // If currentDays sits strictly below the first rung or matches a rung, step forward
        $target = $currentDays < self::INTERVAL_LADDER_DAYS[0]
            ? max(0, $jumps - 1)
            : min(count(self::INTERVAL_LADDER_DAYS) - 1, $idx + $jumps);

        return $this->clampDays(self::INTERVAL_LADDER_DAYS[$target]);
    }

    private function clampDays(int $days): int
    {
        return max(self::MIN_INTERVAL_DAYS, min(self::MAX_INTERVAL_DAYS, $days));
    }
}
