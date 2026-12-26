<?php

namespace App\Services;

use App\Models\Flashcard;
use App\Models\FlashcardDeck;
use App\Models\Reviewer;
use App\Models\Subject;
use App\Models\SubjectTopic;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class SubjectTopicService
{
    public function __construct(
        private readonly ?LearningEvidenceService $evidenceService = null,
        private readonly ?TopicMasteryService $masteryService = null,
    ) {}

    /**
     * Build hierarchical topic tree and flat list for a subject with zero N+1 queries.
     *
     * @return array{tree: array<int, array<string, mixed>>, flat: array<int, array<string, mixed>>, stats: array<string, int>}
     */
    public function forSubject(
        User $user,
        Subject $subject,
        bool $includeArchived = false,
        string $search = '',
    ): array {
        $query = SubjectTopic::query()
            ->where('user_id', $user->id)
            ->where('subject_id', $subject->id)
            ->withCount([
                'flashcards as flashcards_count' => fn ($q) => $q->whereNull('flashcards.archived_at'),
                'flashcardDecks as decks_count' => fn ($q) => $q->whereNull('flashcard_decks.archived_at'),
                'reviewers as reviewers_count',
                'examTopics as exam_topics_count',
            ])
            ->orderBy('display_order')
            ->orderBy('name');

        if (! $includeArchived) {
            $query->active();
        }

        /** @var Collection<int, SubjectTopic> $all */
        $all = $query->get();

        $archivedCount = SubjectTopic::query()
            ->where('user_id', $user->id)
            ->where('subject_id', $subject->id)
            ->archived()
            ->count();

        $activeCount = SubjectTopic::query()
            ->where('user_id', $user->id)
            ->where('subject_id', $subject->id)
            ->active()
            ->count();

        $search = mb_strtolower(trim($search));
        $matchingIds = null;

        if ($search !== '') {
            $byId = $all->keyBy('id');
            $matchingIds = [];
            foreach ($all as $t) {
                $haystack = mb_strtolower($t->name.' '.($t->description ?? ''));
                if (str_contains($haystack, $search)) {
                    $cursor = $t;
                    $seen = [];
                    while ($cursor && ! isset($seen[$cursor->id])) {
                        $seen[$cursor->id] = true;
                        $matchingIds[$cursor->id] = true;
                        $cursor = $cursor->parent_id ? $byId->get($cursor->parent_id) : null;
                    }
                }
            }
            $all = $all->filter(fn (SubjectTopic $t) => isset($matchingIds[$t->id]))->values();
        }

        $formatted = $all->mapWithKeys(fn (SubjectTopic $t) => [$t->id => $this->formatSummary($t)]);
        $childrenMap = [];
        $roots = [];

        foreach ($all as $t) {
            if ($t->parent_id && $formatted->has($t->parent_id)) {
                $childrenMap[$t->parent_id][] = $t->id;
            } else {
                $roots[] = $t->id;
            }
        }

        $buildNode = function (int $id, int $depth = 0) use (&$buildNode, $formatted, $childrenMap): array {
            $node = $formatted->get($id);
            $node['depth'] = $depth;
            $kids = [];
            foreach ($childrenMap[$id] ?? [] as $childId) {
                $kids[] = $buildNode($childId, $depth + 1);
            }
            $node['children'] = $kids;
            $node['subtopics_count'] = count($kids);

            return $node;
        };

        $tree = array_map(fn (int $id) => $buildNode($id, 0), $roots);

        return [
            'tree' => $tree,
            'flat' => $formatted->values()->all(),
            'stats' => [
                'active_count' => $activeCount,
                'archived_count' => $archivedCount,
                'total_count' => $activeCount + $archivedCount,
            ],
        ];
    }

    /**
     * Create a topic or subtopic inside a subject with strict ownership and parent consistency.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, Subject $subject, array $data): SubjectTopic
    {
        $parentId = isset($data['parent_id']) && $data['parent_id'] !== '' ? (int) $data['parent_id'] : null;
        if ($parentId !== null) {
            $this->assertValidParent($user, $subject, $parentId, null);
        }

        $nextOrder = isset($data['display_order'])
            ? (int) $data['display_order']
            : ((int) SubjectTopic::query()
                ->where('user_id', $user->id)
                ->where('subject_id', $subject->id)
                ->where('parent_id', $parentId)
                ->max('display_order')) + 1;

        return SubjectTopic::create([
            'user_id' => $user->id,
            'subject_id' => $subject->id,
            'parent_id' => $parentId,
            'name' => trim((string) $data['name']),
            'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                ? trim((string) $data['description'])
                : null,
            'display_order' => max(0, min(65000, $nextOrder)),
        ]);
    }

    /**
     * Update a topic including safe parent reassignment with cycle protection.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, SubjectTopic $topic, array $data): SubjectTopic
    {
        return DB::transaction(function () use ($user, $topic, $data): SubjectTopic {
            $subject = $topic->subject;

            if (array_key_exists('parent_id', $data)) {
                $newParentId = $data['parent_id'] !== null && $data['parent_id'] !== '' ? (int) $data['parent_id'] : null;
                if ($newParentId !== null) {
                    $this->assertValidParent($user, $subject, $newParentId, $topic->id);
                }
                $topic->parent_id = $newParentId;
            }

            if (array_key_exists('name', $data)) {
                $topic->name = trim((string) $data['name']);
            }
            if (array_key_exists('description', $data)) {
                $desc = trim((string) ($data['description'] ?? ''));
                $topic->description = $desc !== '' ? $desc : null;
            }
            if (array_key_exists('display_order', $data) && $data['display_order'] !== null) {
                $topic->display_order = max(0, min(65000, (int) $data['display_order']));
            }

            $topic->save();

            return $topic->fresh();
        });
    }

    /**
     * Safely archive a topic (and active descendants if requested) without deleting historical evidence.
     *
     * @return array{topic: SubjectTopic, archived_descendants: int}
     */
    public function archive(SubjectTopic $topic, bool $cascadeDescendants = true): array
    {
        return DB::transaction(function () use ($topic, $cascadeDescendants): array {
            $now = now();
            $topic->update(['archived_at' => $now]);

            $archivedDescendants = 0;
            if ($cascadeDescendants) {
                $descendantIds = $this->descendantIds($topic);
                if ($descendantIds !== []) {
                    $archivedDescendants = SubjectTopic::query()
                        ->where('user_id', $topic->user_id)
                        ->whereIn('id', $descendantIds)
                        ->whereNull('archived_at')
                        ->update(['archived_at' => $now]);
                }
            }

            return [
                'topic' => $topic->fresh(),
                'archived_descendants' => $archivedDescendants,
            ];
        });
    }

    /**
     * Restore an archived topic. If its parent is still archived, restore the ancestor chain so the tree stays valid.
     *
     * @return array{topic: SubjectTopic, restored_ancestors: int}
     */
    public function restore(SubjectTopic $topic): array
    {
        return DB::transaction(function () use ($topic): array {
            $topic->update(['archived_at' => null]);

            $restoredAncestors = 0;
            $parentId = $topic->parent_id;
            $visited = [$topic->id => true];

            while ($parentId !== null && ! isset($visited[$parentId])) {
                $visited[$parentId] = true;
                $parent = SubjectTopic::query()
                    ->where('user_id', $topic->user_id)
                    ->find($parentId);

                if (! $parent) {
                    break;
                }

                if ($parent->isArchived()) {
                    $parent->update(['archived_at' => null]);
                    $restoredAncestors++;
                }

                $parentId = $parent->parent_id;
            }

            return [
                'topic' => $topic->fresh(),
                'restored_ancestors' => $restoredAncestors,
            ];
        });
    }

    /**
     * Delete only when the topic (and its subtree) has no historical learning evidence.
     */
    public function deleteIfSafe(SubjectTopic $topic): void
    {
        $ids = array_merge([$topic->id], $this->descendantIds($topic));

        if (Schema::hasTable('learning_evidence_events')) {
            $evidenceCount = DB::table('learning_evidence_events')
                ->where('user_id', $topic->user_id)
                ->whereIn('subject_topic_id', $ids)
                ->count();

            if ($evidenceCount > 0) {
                throw ValidationException::withMessages([
                    'topic' => 'This topic has recorded learning history. Archive it instead so past progress is preserved.',
                ]);
            }
        }

        if (Schema::hasTable('topic_mastery_snapshots')) {
            $snapshotCount = DB::table('topic_mastery_snapshots')
                ->where('user_id', $topic->user_id)
                ->whereIn('subject_topic_id', $ids)
                ->count();

            if ($snapshotCount > 0) {
                throw ValidationException::withMessages([
                    'topic' => 'This topic has mastery history snapshots. Archive it instead to keep your historical records intact.',
                ]);
            }
        }

        DB::transaction(function () use ($topic): void {
            // Re-parent direct children to this topic's parent rather than orphaning unexpectedly
            SubjectTopic::query()
                ->where('user_id', $topic->user_id)
                ->where('parent_id', $topic->id)
                ->update(['parent_id' => $topic->parent_id]);

            $topic->delete();
        });
    }

    /**
     * Sync linked flashcards, decks, and reviewers for a topic — enforcing same user & same subject.
     *
     * @param  array{flashcard_ids?: array<int, int>, deck_ids?: array<int, int>, reviewer_ids?: array<int, int>}  $payload
     */
    public function syncLinks(User $user, SubjectTopic $topic, array $payload): SubjectTopic
    {
        DB::transaction(function () use ($user, $topic, $payload): void {
            if (array_key_exists('flashcard_ids', $payload)) {
                $ids = $this->uniqueIntIds($payload['flashcard_ids']);
                if ($ids !== []) {
                    $validCount = Flashcard::query()
                        ->where('user_id', $user->id)
                        ->whereIn('id', $ids)
                        ->whereHas('deck', fn ($q) => $q->where('subject_id', $topic->subject_id))
                        ->count();

                    if ($validCount !== count($ids)) {
                        throw ValidationException::withMessages([
                            'flashcard_ids' => 'All linked flashcards must belong to you and to the same subject.',
                        ]);
                    }
                }
                $topic->flashcards()->sync($ids);
            }

            if (array_key_exists('deck_ids', $payload)) {
                $ids = $this->uniqueIntIds($payload['deck_ids']);
                if ($ids !== []) {
                    $validCount = FlashcardDeck::query()
                        ->where('user_id', $user->id)
                        ->where('subject_id', $topic->subject_id)
                        ->whereIn('id', $ids)
                        ->count();

                    if ($validCount !== count($ids)) {
                        throw ValidationException::withMessages([
                            'deck_ids' => 'All linked flashcard decks must belong to you and to the same subject.',
                        ]);
                    }
                }
                $topic->flashcardDecks()->sync($ids);
            }

            if (array_key_exists('reviewer_ids', $payload)) {
                $ids = $this->uniqueIntIds($payload['reviewer_ids']);
                if ($ids !== []) {
                    $validCount = Reviewer::query()
                        ->where('user_id', $user->id)
                        ->where('subject_id', $topic->subject_id)
                        ->whereIn('id', $ids)
                        ->count();

                    if ($validCount !== count($ids)) {
                        throw ValidationException::withMessages([
                            'reviewer_ids' => 'All linked reviewers must belong to you and to the same subject.',
                        ]);
                    }
                }
                $topic->reviewers()->sync($ids);
            }

            $topic->touch();
        });

        // Backfill prior reviews from newly linked cards/decks idempotently and refresh today's snapshot
        if (array_key_exists('flashcard_ids', $payload) || array_key_exists('deck_ids', $payload)) {
            $fresh = $topic->fresh();
            if ($fresh && Schema::hasTable('learning_evidence_events')) {
                $evidenceService = $this->evidenceService ?? new LearningEvidenceService;
                $evidenceService->backfillForTopic($fresh);
                $masteryService = $this->masteryService ?? new TopicMasteryService;
                $masteryService->captureSnapshotsForTopics($user, [$fresh->id]);
            }
        }

        return $topic->fresh();
    }

    /**
     * Validate a list of topic IDs belongs to the user and target subject.
     *
     * @param  array<int, mixed>  $topicIds
     * @return array<int, int>
     */
    public function validateTopicIdsForSubject(User $user, int $subjectId, array $topicIds): array
    {
        $ids = $this->uniqueIntIds($topicIds);
        if ($ids === []) {
            return [];
        }

        $validCount = SubjectTopic::query()
            ->where('user_id', $user->id)
            ->where('subject_id', $subjectId)
            ->whereIn('id', $ids)
            ->count();

        if ($validCount !== count($ids)) {
            throw ValidationException::withMessages([
                'topic_ids' => 'Selected topics must belong to you and to the same subject.',
            ]);
        }

        return $ids;
    }

    /**
     * Build breadcrumb ancestors from root to immediate parent.
     *
     * @return array<int, array{id: int, name: string}>
     */
    public function ancestorsOf(SubjectTopic $topic): array
    {
        $chain = [];
        $cursorId = $topic->parent_id;
        $seen = [$topic->id => true];

        while ($cursorId !== null && ! isset($seen[$cursorId])) {
            $seen[$cursorId] = true;
            $parent = SubjectTopic::query()
                ->where('user_id', $topic->user_id)
                ->select('id', 'parent_id', 'name')
                ->find($cursorId);

            if (! $parent) {
                break;
            }

            array_unshift($chain, ['id' => $parent->id, 'name' => $parent->name]);
            $cursorId = $parent->parent_id;
        }

        return $chain;
    }

    /**
     * Return all descendant topic IDs for a topic within its subject.
     *
     * @return array<int, int>
     */
    public function descendantIds(SubjectTopic $topic): array
    {
        $all = SubjectTopic::query()
            ->where('user_id', $topic->user_id)
            ->where('subject_id', $topic->subject_id)
            ->select('id', 'parent_id')
            ->get();

        $byParent = [];
        foreach ($all as $row) {
            if ($row->parent_id !== null) {
                $byParent[$row->parent_id][] = $row->id;
            }
        }

        $result = [];
        $queue = $byParent[$topic->id] ?? [];
        $seen = [$topic->id => true];

        while ($queue !== []) {
            $next = array_shift($queue);
            if (isset($seen[$next])) {
                continue;
            }
            $seen[$next] = true;
            $result[] = $next;
            foreach ($byParent[$next] ?? [] as $childId) {
                $queue[] = $childId;
            }
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function formatSummary(SubjectTopic $t): array
    {
        return [
            'id' => $t->id,
            'subject_id' => $t->subject_id,
            'parent_id' => $t->parent_id,
            'name' => $t->name,
            'description' => $t->description,
            'display_order' => (int) $t->display_order,
            'is_archived' => $t->isArchived(),
            'archived_at' => $t->archived_at?->toIso8601String(),
            'counts' => [
                'flashcards' => (int) ($t->flashcards_count ?? 0),
                'decks' => (int) ($t->decks_count ?? 0),
                'reviewers' => (int) ($t->reviewers_count ?? 0),
                'exam_topics' => (int) ($t->exam_topics_count ?? 0),
            ],
            'created_at' => $t->created_at?->toIso8601String(),
        ];
    }

    private function assertValidParent(User $user, Subject $subject, int $parentId, ?int $selfId): void
    {
        if ($selfId !== null && $parentId === $selfId) {
            throw ValidationException::withMessages([
                'parent_id' => 'A topic cannot be its own parent.',
            ]);
        }

        $parent = SubjectTopic::query()
            ->where('user_id', $user->id)
            ->where('subject_id', $subject->id)
            ->find($parentId);

        if (! $parent) {
            throw ValidationException::withMessages([
                'parent_id' => 'Selected parent topic must belong to the same subject.',
            ]);
        }

        if ($parent->isArchived()) {
            throw ValidationException::withMessages([
                'parent_id' => 'Archived topics cannot be selected as a parent.',
            ]);
        }

        if ($selfId !== null) {
            $cursor = $parent;
            $visited = [$selfId => true];
            while ($cursor !== null) {
                if (isset($visited[$cursor->id])) {
                    throw ValidationException::withMessages([
                        'parent_id' => 'Circular topic hierarchy is not allowed.',
                    ]);
                }
                $visited[$cursor->id] = true;
                $cursor = $cursor->parent_id
                    ? SubjectTopic::query()->where('user_id', $user->id)->find($cursor->parent_id)
                    : null;
            }
        }
    }

    /**
     * @param  array<int, mixed>  $values
     * @return array<int, int>
     */
    private function uniqueIntIds(array $values): array
    {
        return collect($values)
            ->map(fn ($v) => (int) $v)
            ->filter(fn (int $v) => $v > 0)
            ->unique()
            ->values()
            ->all();
    }
}
