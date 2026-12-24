<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Flashcard;
use App\Models\FlashcardReviewSession;
use App\Models\StudyBlock;
use App\Services\LearningAnalyticsService;
use App\Services\ReviewQueueService;
use App\Services\SpacedRepetitionService;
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
            ->with('reviews:id,review_session_id,flashcard_id,rating,is_scheduled')
            ->where('status', 'active')
            ->latest('started_at')
            ->first();

        return response()->json([
            'data' => $session ? $this->formatSession($session) : null,
        ]);
    }

    public function showSession(Request $request, FlashcardReviewSession $session): JsonResponse
    {
        abort_if($session->user_id !== $request->user()->id, 404);
        $session->load('reviews:id,review_session_id,flashcard_id,rating,is_scheduled,next_due_at,next_state,next_interval_days');

        return response()->json(['data' => $this->formatSession($session)]);
    }

    public function submit(
        Request $request,
        FlashcardReviewSession $session,
        SpacedRepetitionService $srs
    ): JsonResponse {
        abort_if($session->user_id !== $request->user()->id, 404);
        if ($session->status !== 'active') {
            return response()->json(['message' => 'This review session is no longer active.'], 422);
        }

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

    public function complete(Request $request, FlashcardReviewSession $session): JsonResponse
    {
        abort_if($session->user_id !== $request->user()->id, 404);

        $validated = $request->validate([
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:28800'],
            'study_block_id' => ['nullable', Rule::exists('study_blocks', 'id')->where('user_id', $request->user()->id)],
            'skip_study_session' => ['nullable', 'boolean'],
        ]);

        if ($session->status === 'completed') {
            $session->load('reviews:id,review_session_id,rating,is_scheduled');

            return response()->json([
                'message' => 'Session already completed.',
                'data' => $this->formatSession($session),
            ]);
        }

        $user = $request->user();
        $completed = DB::transaction(function () use ($user, $session, $validated): FlashcardReviewSession {
            $now = CarbonImmutable::now();
            $elapsed = isset($validated['duration_seconds'])
                ? (int) $validated['duration_seconds']
                : max(0, (int) $session->started_at->diffInSeconds($now));

            $blockId = $validated['study_block_id'] ?? $session->study_block_id;
            $studySessionId = $session->study_session_id;

            // Record one StudySession only if >= 1 minute focused and not already linked (zero double-counting with Focus Mode)
            $durationMinutes = (int) round($elapsed / 60);
            if (! ($validated['skip_study_session'] ?? false) && $studySessionId === null && $durationMinutes >= 1) {
                $subjectId = $session->deck?->subject_id
                    ?? ($blockId ? StudyBlock::query()->where('user_id', $user->id)->find($blockId)?->subject_id : null)
                    ?? $user->subjects()->active()->value('id');

                if ($subjectId) {
                    $studySession = $user->studySessions()->create([
                        'subject_id' => $subjectId,
                        'study_block_id' => $blockId,
                        'duration_minutes' => min(480, $durationMinutes),
                        'session_date' => $now->toDateString(),
                        'notes' => "Flashcard {$session->mode} session ({$session->cards_reviewed} card reviews).",
                        'focus_rating' => null,
                    ]);
                    $studySessionId = $studySession->id;
                }
            }

            if ($blockId) {
                StudyBlock::query()
                    ->where('user_id', $user->id)
                    ->whereKey($blockId)
                    ->where('status', 'scheduled')
                    ->update(['status' => 'completed', 'completed_at' => $now]);
            }

            $session->update([
                'status' => 'completed',
                'completed_at' => $now,
                'duration_seconds' => $elapsed,
                'study_block_id' => $blockId,
                'study_session_id' => $studySessionId,
            ]);

            return $session->fresh('reviews:id,review_session_id,rating,is_scheduled');
        });

        return response()->json([
            'message' => 'Review session completed.',
            'data' => $this->formatSession($completed),
        ]);
    }

    public function analytics(Request $request, LearningAnalyticsService $analyticsService): JsonResponse
    {
        return response()->json($analyticsService->buildForUser($request->user()));
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSession(FlashcardReviewSession $s): array
    {
        $ratings = ['again' => 0, 'hard' => 0, 'good' => 0, 'easy' => 0];
        if ($s->relationLoaded('reviews')) {
            foreach ($s->reviews as $r) {
                if (isset($ratings[$r->rating])) {
                    $ratings[$r->rating]++;
                }
            }
        }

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
            'rating_breakdown' => $ratings,
        ];
    }
}
