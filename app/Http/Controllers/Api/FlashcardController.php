<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Flashcard;
use App\Models\FlashcardDeck;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FlashcardController extends Controller
{
    public function indexDecks(Request $request): JsonResponse
    {
        $user = $request->user();
        $now = CarbonImmutable::now();
        $todayStart = $now->startOfDay();
        $showArchived = $request->boolean('archived');

        $query = $user->flashcardDecks()
            ->with(['subject:id,name,code,color,archived_at', 'cards' => fn ($q) => $q->active()->select('id', 'deck_id', 'state', 'due_at', 'last_reviewed_at')])
            ->orderBy('name');

        if ($showArchived) {
            $query->where(fn ($q) => $q->whereNotNull('archived_at')->orWhereHas('subject', fn ($sq) => $sq->whereNotNull('archived_at')));
        } else {
            $query->active()->whereHas('subject', fn ($sq) => $sq->active());
        }

        if ($request->filled('subject_id')) {
            $query->where('subject_id', (int) $request->input('subject_id'));
        }
        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%"));
        }

        $decks = $query->get()->map(fn (FlashcardDeck $d) => $this->formatDeck($d, $now, $todayStart))->values();

        return response()->json(['data' => $decks]);
    }

    public function storeDeck(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $validated = $request->validate([
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('user_id', $userId)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $deck = $request->user()->flashcardDecks()->create($validated);
        $deck->load(['subject:id,name,code,color,archived_at', 'cards']);

        return response()->json([
            'message' => 'Flashcard deck created.',
            'data' => $this->formatDeck($deck, CarbonImmutable::now(), CarbonImmutable::today()),
        ], 201);
    }

    public function showDeck(Request $request, FlashcardDeck $deck): JsonResponse
    {
        abort_if($deck->user_id !== $request->user()->id, 404);
        $deck->load(['subject:id,name,code,color,archived_at', 'cards' => fn ($q) => $q->active()->select('id', 'deck_id', 'state', 'due_at', 'last_reviewed_at')]);

        return response()->json([
            'data' => $this->formatDeck($deck, CarbonImmutable::now(), CarbonImmutable::today()),
        ]);
    }

    public function updateDeck(Request $request, FlashcardDeck $deck): JsonResponse
    {
        abort_if($deck->user_id !== $request->user()->id, 404);
        $userId = $request->user()->id;

        $validated = $request->validate([
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('user_id', $userId)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $deck->update($validated);
        $deck->load(['subject:id,name,code,color,archived_at', 'cards' => fn ($q) => $q->active()]);

        return response()->json([
            'message' => 'Deck updated.',
            'data' => $this->formatDeck($deck, CarbonImmutable::now(), CarbonImmutable::today()),
        ]);
    }

    public function archiveDeck(Request $request, FlashcardDeck $deck): JsonResponse
    {
        abort_if($deck->user_id !== $request->user()->id, 404);
        $deck->update(['archived_at' => now()]);

        return response()->json(['message' => 'Deck archived. Cards and review history are preserved.']);
    }

    public function restoreDeck(Request $request, FlashcardDeck $deck): JsonResponse
    {
        abort_if($deck->user_id !== $request->user()->id, 404);
        $deck->update(['archived_at' => null]);

        return response()->json(['message' => 'Deck restored.']);
    }

    public function destroyDeck(Request $request, FlashcardDeck $deck): JsonResponse
    {
        abort_if($deck->user_id !== $request->user()->id, 404);
        $deck->delete();

        return response()->json(['message' => 'Deck deleted.']);
    }

    public function indexCards(Request $request): JsonResponse
    {
        $user = $request->user();
        $showArchived = $request->boolean('archived');

        $query = $user->flashcards()
            ->with(['deck.subject:id,name,code,color,archived_at', 'reviewer:id,title,topic,confidence_level'])
            ->orderByDesc('id');

        if ($showArchived) {
            $query->whereNotNull('archived_at');
        } else {
            $query->active();
        }

        if ($request->filled('deck_id')) {
            $query->where('deck_id', (int) $request->input('deck_id'));
        }
        if ($request->filled('subject_id')) {
            $query->whereHas('deck', fn ($q) => $q->where('subject_id', (int) $request->input('subject_id')));
        }
        if ($request->filled('state') && in_array($request->input('state'), Flashcard::STATES, true)) {
            $query->where('state', $request->input('state'));
        }
        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(fn ($q) => $q
                ->where('front', 'like', "%{$search}%")
                ->orWhere('back', 'like', "%{$search}%")
                ->orWhere('topic', 'like', "%{$search}%"));
        }

        $cards = $query->paginate(min(100, max(10, (int) $request->input('per_page', 30))));

        return response()->json([
            'data' => collect($cards->items())->map(fn (Flashcard $c) => $this->formatCard($c))->values(),
            'meta' => [
                'current_page' => $cards->currentPage(),
                'last_page' => $cards->lastPage(),
                'total' => $cards->total(),
            ],
        ]);
    }

    public function storeCard(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $this->validateCard($request, $user->id);

        // Verify reviewer belongs to the same subject as the selected deck when supplied
        $deck = FlashcardDeck::query()->where('user_id', $user->id)->findOrFail($validated['deck_id']);
        if (! empty($validated['reviewer_id'])) {
            $reviewer = $user->reviewers()->findOrFail($validated['reviewer_id']);
            if ($reviewer->subject_id !== $deck->subject_id) {
                return response()->json(['message' => 'Linked reviewer must belong to the same subject as the deck.'], 422);
            }
        }

        $card = $user->flashcards()->create([
            ...$validated,
            'state' => 'new',
            'interval_days' => 0,
            'learning_step' => 0,
            'repetition_count' => 0,
            'lapse_count' => 0,
            'version' => 1,
        ]);

        $card->load(['deck.subject:id,name,code,color,archived_at', 'reviewer:id,title,topic,confidence_level']);

        return response()->json([
            'message' => 'Flashcard created.',
            'data' => $this->formatCard($card),
        ], 201);
    }

    public function updateCard(Request $request, Flashcard $card): JsonResponse
    {
        abort_if($card->user_id !== $request->user()->id, 404);
        $user = $request->user();
        $validated = $this->validateCard($request, $user->id);

        $deck = FlashcardDeck::query()->where('user_id', $user->id)->findOrFail($validated['deck_id']);
        if (! empty($validated['reviewer_id'])) {
            $reviewer = $user->reviewers()->findOrFail($validated['reviewer_id']);
            if ($reviewer->subject_id !== $deck->subject_id) {
                return response()->json(['message' => 'Linked reviewer must belong to the same subject as the deck.'], 422);
            }
        }

        $card->update($validated);
        $card->load(['deck.subject:id,name,code,color,archived_at', 'reviewer:id,title,topic,confidence_level']);

        return response()->json([
            'message' => 'Flashcard updated.',
            'data' => $this->formatCard($card),
        ]);
    }

    public function duplicateCard(Request $request, Flashcard $card): JsonResponse
    {
        abort_if($card->user_id !== $request->user()->id, 404);

        $copy = $request->user()->flashcards()->create([
            'deck_id' => $card->deck_id,
            'reviewer_id' => $card->reviewer_id,
            'front' => $card->front,
            'back' => $card->back,
            'hint' => $card->hint,
            'topic' => $card->topic,
            'notes' => $card->notes,
            'tags' => $card->tags,
            'state' => 'new',
            'interval_days' => 0,
            'learning_step' => 0,
            'repetition_count' => 0,
            'lapse_count' => 0,
            'version' => 1,
        ]);

        $copy->load(['deck.subject:id,name,code,color,archived_at', 'reviewer:id,title,topic,confidence_level']);

        return response()->json([
            'message' => 'Flashcard duplicated as a new card.',
            'data' => $this->formatCard($copy),
        ], 201);
    }

    public function archiveCard(Request $request, Flashcard $card): JsonResponse
    {
        abort_if($card->user_id !== $request->user()->id, 404);
        $card->update(['archived_at' => now()]);

        return response()->json(['message' => 'Flashcard archived. Review history is preserved.']);
    }

    public function restoreCard(Request $request, Flashcard $card): JsonResponse
    {
        abort_if($card->user_id !== $request->user()->id, 404);
        $card->update(['archived_at' => null]);

        return response()->json(['message' => 'Flashcard restored.']);
    }

    public function destroyCard(Request $request, Flashcard $card): JsonResponse
    {
        abort_if($card->user_id !== $request->user()->id, 404);
        $card->delete();

        return response()->json(['message' => 'Flashcard deleted.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCard(Request $request, int $userId): array
    {
        return $request->validate([
            'deck_id' => ['required', Rule::exists('flashcard_decks', 'id')->where('user_id', $userId)],
            'reviewer_id' => ['nullable', Rule::exists('reviewers', 'id')->where('user_id', $userId)],
            'front' => ['required', 'string', 'max:2000'],
            'back' => ['required', 'string', 'max:4000'],
            'hint' => ['nullable', 'string', 'max:500'],
            'topic' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'tags' => ['nullable', 'array', 'max:10'],
            'tags.*' => ['string', 'max:40'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDeck(FlashcardDeck $d, CarbonImmutable $now, CarbonImmutable $todayStart): array
    {
        $cards = $d->cards;
        $newCount = $cards->where('state', 'new')->count();
        $relearningCount = $cards->where('state', 'relearning')->count();
        $overdueCount = $cards->filter(fn ($c) => $c->state === 'review' && $c->due_at && $c->due_at->lt($todayStart))->count();
        $dueCount = $cards->filter(fn ($c) => in_array($c->state, ['learning', 'relearning', 'review'], true) && $c->due_at && $c->due_at->lte($now))->count();
        $lastReviewed = $cards->pluck('last_reviewed_at')->filter()->max();

        return [
            'id' => $d->id,
            'subject_id' => $d->subject_id,
            'name' => $d->name,
            'description' => $d->description,
            'is_archived' => $d->isArchived(),
            'archived_at' => $d->archived_at?->toIso8601String(),
            'subject' => $d->subject ? [
                'id' => $d->subject->id,
                'name' => $d->subject->name,
                'code' => $d->subject->code,
                'color' => $d->subject->color,
                'is_archived' => $d->subject->isArchived(),
            ] : null,
            'stats' => [
                'total_cards' => $cards->count(),
                'new_cards' => $newCount,
                'due_cards' => $dueCount,
                'overdue_cards' => $overdueCount,
                'relearning_cards' => $relearningCount,
                'last_reviewed_at' => $lastReviewed?->toIso8601String(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatCard(Flashcard $c): array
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
            'last_reviewed_at' => $c->last_reviewed_at?->toIso8601String(),
            'version' => (int) $c->version,
            'is_archived' => $c->isArchived(),
            'deck' => $c->deck ? [
                'id' => $c->deck->id,
                'name' => $c->deck->name,
                'subject_id' => $c->deck->subject_id,
                'is_archived' => $c->deck->isArchived(),
                'subject' => $c->deck->subject ? [
                    'id' => $c->deck->subject->id,
                    'name' => $c->deck->subject->name,
                    'code' => $c->deck->subject->code,
                    'color' => $c->deck->subject->color,
                ] : null,
            ] : null,
            'reviewer' => $c->reviewer ? [
                'id' => $c->reviewer->id,
                'title' => $c->reviewer->title,
                'topic' => $c->reviewer->topic,
                'confidence_level' => $c->reviewer->confidence_level,
            ] : null,
        ];
    }
}
