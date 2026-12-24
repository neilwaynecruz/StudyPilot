<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use App\Models\SubjectTopic;
use App\Services\SubjectTopicService;
use App\Services\TopicMasteryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubjectTopicController extends Controller
{
    public function indexAll(Request $request, SubjectTopicService $service): JsonResponse
    {
        $user = $request->user();
        $includeArchived = $request->boolean('include_archived');
        $search = trim((string) $request->query('search', ''));

        $query = $user->subjectTopics()
            ->with(['subject:id,name,code,color,archived_at'])
            ->withCount([
                'flashcards as flashcards_count' => fn ($q) => $q->whereNull('flashcards.archived_at'),
                'flashcardDecks as decks_count' => fn ($q) => $q->whereNull('flashcard_decks.archived_at'),
                'reviewers as reviewers_count',
                'examTopics as exam_topics_count',
            ])
            ->whereHas('subject', fn ($q) => $includeArchived ? $q : $q->active())
            ->orderBy('subject_id')
            ->orderBy('display_order')
            ->orderBy('name');

        if (! $includeArchived) {
            $query->active();
        }
        if ($request->filled('subject_id')) {
            $query->where('subject_id', (int) $request->query('subject_id'));
        }
        if ($search !== '') {
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%"));
        }

        $items = $query->get()->map(function (SubjectTopic $t) use ($service): array {
            $row = $service->formatSummary($t);
            $row['subject'] = $t->subject ? [
                'id' => $t->subject->id,
                'name' => $t->subject->name,
                'code' => $t->subject->code,
                'color' => $t->subject->color,
                'is_archived' => $t->subject->isArchived(),
            ] : null;

            return $row;
        })->values();

        return response()->json(['data' => $items]);
    }

    public function indexForSubject(
        Request $request,
        Subject $subject,
        SubjectTopicService $service,
        TopicMasteryService $masteryService,
    ): JsonResponse {
        abort_if($subject->user_id !== $request->user()->id, 404);

        $includeArchived = $request->boolean('include_archived');
        $result = $service->forSubject(
            $request->user(),
            $subject,
            $includeArchived,
            (string) $request->query('search', '')
        );

        $masteryMap = $masteryService->evaluateAllForUser($request->user(), $subject->id, $includeArchived);
        $attachMastery = function (array $nodes) use (&$attachMastery, $masteryMap): array {
            return array_map(function (array $node) use (&$attachMastery, $masteryMap): array {
                $node['mastery'] = $masteryMap[$node['id']] ?? null;
                if (! empty($node['children'])) {
                    $node['children'] = $attachMastery($node['children']);
                }

                return $node;
            }, $nodes);
        };

        $result['tree'] = $attachMastery($result['tree']);
        $result['flat'] = array_map(function (array $item) use ($masteryMap): array {
            $item['mastery'] = $masteryMap[$item['id']] ?? null;

            return $item;
        }, $result['flat']);

        return response()->json($result);
    }

    public function store(Request $request, Subject $subject, SubjectTopicService $service): JsonResponse
    {
        abort_if($subject->user_id !== $request->user()->id, 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:1500'],
            'parent_id' => ['nullable', 'integer'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:65000'],
            'flashcard_ids' => ['sometimes', 'array'],
            'flashcard_ids.*' => ['integer'],
            'deck_ids' => ['sometimes', 'array'],
            'deck_ids.*' => ['integer'],
            'reviewer_ids' => ['sometimes', 'array'],
            'reviewer_ids.*' => ['integer'],
        ]);

        $topic = $service->create($request->user(), $subject, $validated);

        if (array_key_exists('flashcard_ids', $validated) || array_key_exists('deck_ids', $validated) || array_key_exists('reviewer_ids', $validated)) {
            $topic = $service->syncLinks($request->user(), $topic, $validated);
        }

        $topic->loadCount([
            'flashcards as flashcards_count' => fn ($q) => $q->whereNull('flashcards.archived_at'),
            'flashcardDecks as decks_count' => fn ($q) => $q->whereNull('flashcard_decks.archived_at'),
            'reviewers as reviewers_count',
            'examTopics as exam_topics_count',
        ]);

        return response()->json([
            'message' => 'Topic created.',
            'data' => $service->formatSummary($topic),
        ], 201);
    }

    public function show(
        Request $request,
        SubjectTopic $topic,
        SubjectTopicService $service,
        TopicMasteryService $masteryService,
    ): JsonResponse {
        abort_if($topic->user_id !== $request->user()->id, 404);

        $topic->load([
            'subject:id,name,code,color,archived_at',
            'children' => fn ($q) => $q->withCount([
                'flashcards as flashcards_count' => fn ($cq) => $cq->whereNull('flashcards.archived_at'),
                'flashcardDecks as decks_count' => fn ($cq) => $cq->whereNull('flashcard_decks.archived_at'),
                'reviewers as reviewers_count',
                'examTopics as exam_topics_count',
            ]),
            'flashcards' => fn ($q) => $q->active()->with('deck:id,name')->select('flashcards.id', 'flashcards.deck_id', 'flashcards.front', 'flashcards.state', 'flashcards.due_at', 'flashcards.last_reviewed_at'),
            'flashcardDecks' => fn ($q) => $q->active()->withCount(['cards as active_cards_count' => fn ($cq) => $cq->whereNull('archived_at')]),
            'reviewers' => fn ($q) => $q->select('reviewers.id', 'reviewers.title', 'reviewers.topic', 'reviewers.confidence_level', 'reviewers.last_reviewed_at'),
            'examTopics.examPreparation.task:id,title,due_date,status',
        ]);

        $topic->loadCount([
            'flashcards as flashcards_count' => fn ($q) => $q->whereNull('flashcards.archived_at'),
            'flashcardDecks as decks_count' => fn ($q) => $q->whereNull('flashcard_decks.archived_at'),
            'reviewers as reviewers_count',
            'examTopics as exam_topics_count',
        ]);

        $data = $service->formatSummary($topic);
        $data['subject'] = $topic->subject ? [
            'id' => $topic->subject->id,
            'name' => $topic->subject->name,
            'code' => $topic->subject->code,
            'color' => $topic->subject->color,
            'is_archived' => $topic->subject->isArchived(),
        ] : null;
        $data['ancestors'] = $service->ancestorsOf($topic);
        $data['children'] = $topic->children->map(fn (SubjectTopic $c) => $service->formatSummary($c))->values()->all();
        $data['flashcards'] = $topic->flashcards->map(fn ($c) => [
            'id' => $c->id,
            'deck_id' => $c->deck_id,
            'deck_name' => $c->deck?->name,
            'front' => $c->front,
            'state' => $c->state,
            'due_at' => $c->due_at?->toIso8601String(),
            'last_reviewed_at' => $c->last_reviewed_at?->toIso8601String(),
        ])->values()->all();
        $data['decks'] = $topic->flashcardDecks->map(fn ($d) => [
            'id' => $d->id,
            'name' => $d->name,
            'active_cards_count' => (int) ($d->active_cards_count ?? 0),
        ])->values()->all();
        $data['reviewers'] = $topic->reviewers->map(fn ($r) => [
            'id' => $r->id,
            'title' => $r->title,
            'topic' => $r->topic,
            'confidence_level' => $r->confidence_level,
            'confidence_label' => $r->confidenceLabel(),
            'is_weak' => $r->isWeak(),
            'last_reviewed_at' => $r->last_reviewed_at?->toIso8601String(),
        ])->values()->all();
        $data['exam_topics'] = $topic->examTopics->map(fn ($et) => [
            'id' => $et->id,
            'title' => $et->title,
            'is_reviewed' => (bool) $et->is_reviewed,
            'exam_task_id' => $et->examPreparation?->task?->id,
            'exam_title' => $et->examPreparation?->task?->title,
            'exam_due_date' => $et->examPreparation?->task?->due_date?->toDateString(),
        ])->values()->all();
        $data['mastery'] = $masteryService->evaluateTopic($request->user(), $topic);

        return response()->json(['data' => $data]);
    }

    public function mastery(Request $request, SubjectTopic $topic, TopicMasteryService $masteryService): JsonResponse
    {
        abort_if($topic->user_id !== $request->user()->id, 404);

        return response()->json([
            'data' => [
                'topic_id' => $topic->id,
                'name' => $topic->name,
                'subject_id' => $topic->subject_id,
                'mastery' => $masteryService->evaluateTopic($request->user(), $topic),
            ],
        ]);
    }

    public function update(Request $request, SubjectTopic $topic, SubjectTopicService $service): JsonResponse
    {
        abort_if($topic->user_id !== $request->user()->id, 404);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:140'],
            'description' => ['nullable', 'string', 'max:1500'],
            'parent_id' => ['nullable', 'integer'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:65000'],
        ]);

        $updated = $service->update($request->user(), $topic, $validated);
        $updated->loadCount([
            'flashcards as flashcards_count' => fn ($q) => $q->whereNull('flashcards.archived_at'),
            'flashcardDecks as decks_count' => fn ($q) => $q->whereNull('flashcard_decks.archived_at'),
            'reviewers as reviewers_count',
            'examTopics as exam_topics_count',
        ]);

        return response()->json([
            'message' => 'Topic updated.',
            'data' => $service->formatSummary($updated),
        ]);
    }

    public function archive(Request $request, SubjectTopic $topic, SubjectTopicService $service): JsonResponse
    {
        abort_if($topic->user_id !== $request->user()->id, 404);

        $cascade = $request->boolean('cascade_descendants', true);
        $result = $service->archive($topic, $cascade);

        return response()->json([
            'message' => "Archived {$topic->name}. Linked materials and learning history are preserved.",
            'archived_descendants' => $result['archived_descendants'],
            'data' => $service->formatSummary($result['topic']),
        ]);
    }

    public function restore(Request $request, SubjectTopic $topic, SubjectTopicService $service): JsonResponse
    {
        abort_if($topic->user_id !== $request->user()->id, 404);

        $result = $service->restore($topic);

        return response()->json([
            'message' => "Restored {$topic->name}.",
            'restored_ancestors' => $result['restored_ancestors'],
            'data' => $service->formatSummary($result['topic']),
        ]);
    }

    public function destroy(Request $request, SubjectTopic $topic, SubjectTopicService $service): JsonResponse
    {
        abort_if($topic->user_id !== $request->user()->id, 404);

        $service->deleteIfSafe($topic);

        return response()->json(['message' => 'Topic deleted.']);
    }

    public function syncLinks(Request $request, SubjectTopic $topic, SubjectTopicService $service): JsonResponse
    {
        abort_if($topic->user_id !== $request->user()->id, 404);

        $validated = $request->validate([
            'flashcard_ids' => ['sometimes', 'array'],
            'flashcard_ids.*' => ['integer'],
            'deck_ids' => ['sometimes', 'array'],
            'deck_ids.*' => ['integer'],
            'reviewer_ids' => ['sometimes', 'array'],
            'reviewer_ids.*' => ['integer'],
        ]);

        $updated = $service->syncLinks($request->user(), $topic, $validated);
        $updated->loadCount([
            'flashcards as flashcards_count' => fn ($q) => $q->whereNull('flashcards.archived_at'),
            'flashcardDecks as decks_count' => fn ($q) => $q->whereNull('flashcard_decks.archived_at'),
            'reviewers as reviewers_count',
            'examTopics as exam_topics_count',
        ]);

        return response()->json([
            'message' => 'Topic links updated.',
            'data' => $service->formatSummary($updated),
        ]);
    }
}
