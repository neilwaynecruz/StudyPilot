<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Flashcard;
use App\Models\FlashcardReviewSession;
use App\Models\LearningEvidenceEvent;
use App\Models\StudyBlock;
use App\Services\LearningAnalyticsService;
use App\Services\ReviewQueueService;
use App\Services\SpacedRepetitionService;
use App\Services\TopicMasteryService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReviewController extends Controller
{
    public function queue(Request $request, ReviewQueueService $queueService): JsonResponse
    {
        $mode = in_array($request->input('mode'), FlashcardReviewSession::MODES, true)
            ? $request->input('mode')
            : 'scheduled';

        $data = $queueService->build(
            $request->user(),
            $request->filled('deck_id') ? (int) $request->input('deck_id') : null,
            $request->filled('subject_id') ? (int) $request->input('subject_id') : null,
            $request->filled('exam_preparation_id') ? (int) $request->input('exam_preparation_id') : null,
            $mode,
            null,
            $request->filled('topic_id') ? (int) $request->input('topic_id') : null
        );

        return response()->json($data);
    }

    public function startSession(Request $request, ReviewQueueService $queueService): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'mode' => ['required', Rule::in(FlashcardReviewSession::MODES)],
            'deck_id' => ['nullable', Rule::exists('flashcard_decks', 'id')->where('user_id', $user->id)],
            'subject_id' => ['nullable', Rule::exists('subjects', 'id')->where('user_id', $user->id)],
            'exam_preparation_id' => ['nullable', Rule::exists('exam_preparations', 'id')->where('user_id', $user->id)],
            'study_block_id' => ['nullable', Rule::exists('study_blocks', 'id')->where('user_id', $user->id)],
            'topic_id' => ['nullable', Rule::exists('subject_topics', 'id')->where('user_id', $user->id)],
        ]);

        $queue = $queueService->build(
            $user,
            $validated['deck_id'] ?? null,
            $validated['subject_id'] ?? null,
            $validated['exam_preparation_id'] ?? null,
            $validated['mode'],
            null,
            isset($validated['topic_id']) ? (int) $validated['topic_id'] : null
        );

        $session = $user->flashcardReviewSessions()->create([
            'deck_id' => $validated['deck_id'] ?? null,
            'exam_preparation_id' => $validated['exam_preparation_id'] ?? null,
            'study_block_id' => $validated['study_block_id'] ?? null,
            'mode' => $validated['mode'],
            'status' => 'active',
            'started_at' => CarbonImmutable::now(),
        ]);

        return response()->json([
            'session' => $this->formatSession($session),
            'queue' => $queue,
        ], 201);
    }

    public function activeSession(Request $request): JsonResponse
    {
        $session = $request->user()->flashcardReviewSessions()
            ->where('status', 'active')
            ->latest('started_at')
            ->first();

        return response()->json([
            'data' => $session ? $this->formatSession($session, $this->ratingCounts($session)) : null,
        ]);
    }

    public function showSession(Request $request, FlashcardReviewSession $session): JsonResponse
    {
        abort_if($session->user_id !== $request->user()->id, 404);

        return response()->json(['data' => $this->formatSession($session, $this->ratingCounts($session))]);
    }

    public function submit(
        Request $request,
        int $session,
        SpacedRepetitionService $srs
    ): JsonResponse {
        $validated = $request->validate([
            'flashcard_id' => ['required', 'integer'],
            'rating' => ['required', Rule::in(Flashcard::RATINGS)],
            'idempotency_key' => ['required', 'string', 'max:64'],
            'expected_version' => ['nullable', 'integer', 'min:1'],
        ]);

        $result = $srs->submitReview(
            $request->user(),
            $session,
            (int) $validated['flashcard_id'],
            $validated['rating'],
            $validated['idempotency_key'],
            isset($validated['expected_version']) ? (int) $validated['expected_version'] : null,
        );

        $card = $result['card'];

        return response()->json([
            'duplicate' => $result['duplicate'],
            'summary' => $result['summary'],
            'review' => [
                'id' => $result['review']->id,
                'rating' => $result['review']->rating,
                'is_scheduled' => (bool) $result['review']->is_scheduled,
                'prev_state' => $result['review']->prev_state,
                'next_state' => $result['review']->next_state,
                'next_interval_days' => (int) $result['review']->next_interval_days,
                'next_due_at' => $result['review']->next_due_at?->toIso8601String(),
                'algorithm_version' => $result['review']->algorithm_version,
            ],
            'card' => [
                'id' => $card->id,
                'state' => $card->state,
                'interval_days' => (int) $card->interval_days,
                'due_at' => $card->due_at?->toIso8601String(),
                'due_date' => $card->due_at?->toDateString(),
                'version' => (int) $card->version,
                'lapse_count' => (int) $card->lapse_count,
                'repetition_count' => (int) $card->repetition_count,
            ],
        ]);
    }

    public function complete(Request $request, int $session, TopicMasteryService $masteryService): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:28800'],
            'study_block_id' => ['nullable', Rule::exists('study_blocks', 'id')->where('user_id', $user->id)],
            'skip_study_session' => ['nullable', 'boolean'],
        ]);

        $wasAlreadyCompleted = false;
        $completed = DB::transaction(function () use ($user, $session, $validated, &$wasAlreadyCompleted): FlashcardReviewSession {
            $sessionModel = $user->flashcardReviewSessions()->lockForUpdate()->findOrFail($session);
            if ($sessionModel->status === 'completed') {
                $wasAlreadyCompleted = true;

                return $sessionModel;
            }
            abort_unless($sessionModel->status === 'active', 422, 'This review session is no longer active.');

            $now = CarbonImmutable::now();
            $elapsed = isset($validated['duration_seconds'])
                ? (int) $validated['duration_seconds']
                : max(0, (int) $sessionModel->started_at->diffInSeconds($now));

            $blockId = $validated['study_block_id'] ?? $sessionModel->study_block_id;
            $studySessionId = $sessionModel->study_session_id;

            $durationMinutes = intdiv($elapsed, 60);
            if ($sessionModel->cards_reviewed > 0 && ! ($validated['skip_study_session'] ?? false) && $studySessionId === null && $durationMinutes >= 1) {
                $subjectId = $sessionModel->deck()->value('subject_id')
                    ?? ($blockId ? $user->studyBlocks()->whereKey($blockId)->value('subject_id') : null)
                    ?? $user->subjects()->active()->value('id');

                if ($subjectId) {
                    $studySession = $user->studySessions()->create([
                        'subject_id' => $subjectId,
                        'study_block_id' => $blockId,
                        'duration_minutes' => min(480, $durationMinutes),
                        'session_date' => $now->toDateString(),
                        'notes' => "Flashcard {$sessionModel->mode} session ({$sessionModel->cards_reviewed} card reviews).",
                        'focus_rating' => null,
                    ]);
                    $studySessionId = $studySession->id;
                }
            }

            if ($blockId && $sessionModel->cards_reviewed > 0) {
                StudyBlock::query()
                    ->where('user_id', $user->id)
                    ->whereKey($blockId)
                    ->where('status', 'scheduled')
                    ->update(['status' => 'completed', 'completed_at' => $now]);
            }

            $sessionModel->update([
                'status' => 'completed',
                'completed_at' => $now,
                'duration_seconds' => $elapsed,
                'study_block_id' => $blockId,
                'study_session_id' => $studySessionId,
            ]);

            return $sessionModel;
        }, attempts: 3);

        if (! $wasAlreadyCompleted && $completed->cards_reviewed > 0) {
            $reviewIds = $completed->reviews()->pluck('id')->all();
            if ($reviewIds !== []) {
                $topicIds = LearningEvidenceEvent::query()
                    ->where('user_id', $user->id)
                    ->where('source_module', 'flashcard')
                    ->whereIn('source_id', $reviewIds)
                    ->distinct()
                    ->pluck('subject_topic_id')
                    ->all();

                if ($topicIds !== []) {
                    $masteryService->captureSnapshotsForTopics($user, $topicIds);
                }
            }
        }

        return response()->json([
            'message' => $wasAlreadyCompleted ? 'Session already completed.' : 'Review session completed.',
            'data' => $this->formatSession($completed, $this->ratingCounts($completed)),
        ]);
    }

    public function analytics(Request $request, LearningAnalyticsService $analyticsService): JsonResponse
    {
        return response()->json($analyticsService->buildForUser($request->user()));
    }

    /**
     * @return array<string, mixed>
     */
    private function ratingCounts(FlashcardReviewSession $session): array
    {
        return $session->reviews()->toBase()
            ->selectRaw('rating, COUNT(*) as total')->groupBy('rating')
            ->pluck('total', 'rating')->map(fn ($count) => (int) $count)->all();
    }

    private function formatSession(FlashcardReviewSession $s, array $ratings = []): array
    {
        return [
            'id' => $s->id,
            'deck_id' => $s->deck_id,
            'exam_preparation_id' => $s->exam_preparation_id,
            'study_block_id' => $s->study_block_id,
            'study_session_id' => $s->study_session_id,
            'mode' => $s->mode,
            'status' => $s->status,
            'started_at' => $s->started_at?->toIso8601String(),
            'completed_at' => $s->completed_at?->toIso8601String(),
            'duration_seconds' => (int) $s->duration_seconds,
            'cards_reviewed' => (int) $s->cards_reviewed,
            'rating_breakdown' => array_replace(array_fill_keys(Flashcard::RATINGS, 0), $ratings),
        ];
    }
}
