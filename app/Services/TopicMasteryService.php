<?php

namespace App\Services;

use App\Models\Flashcard;
use App\Models\LearningEvidenceEvent;
use App\Models\Reviewer;
use App\Models\SubjectTopic;
use App\Models\TopicMasterySnapshot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Rule-based, versioned topic mastery engine (mastery-v1).
 *
 * Honest evidence model:
 * - Mode 1 (Active recall only, assessment_count < 3): M = round(100 * (0.55R + 0.25C + 0.20S))
 * - Mode 2 (Assessment + active recall, assessment_count >= 3): M = round(100 * (0.45A + 0.30R + 0.15C + 0.10S))
 * - Self-reported confidence is NEVER folded into M; it is tracked separately for divergence detection.
 * - Disclaimer: Rule-based indicator of recorded practice performance, not a scientifically validated knowledge test.
 */
final class TopicMasteryService
{
    public const ALGORITHM_VERSION = 'mastery-v1';

    public const MIN_EVENTS = 3;

    public const MIN_ASSESSMENT_EVENTS_FOR_MODE_2 = 3;

    public const FREE_PRACTICE_EVENT_WEIGHT = 0.45;

    public const FREE_PRACTICE_MAX_SHARE = 0.25;

    public const RECENCY_HALF_LIFE_DAYS = 30.0;

    public const MATURITY_TARGET_DAYS = 14.0;

    public const STATUS_LABELS = [
        'insufficient_data' => 'Insufficient Data',
        'needs_attention' => 'Needs Attention',
        'developing' => 'Developing',
        'proficient' => 'Proficient',
        'strong_retention' => 'Strong Retention',
    ];

    public const CONFIDENCE_RANK = [
        'not_understood' => 1,
        'little' => 2,
        'can_explain' => 3,
        'ready' => 4,
    ];

    /**
     * Pure deterministic calculation from normalized evidence, linked active cards, and separate self-confidence.
     *
     * @param  Collection<int, LearningEvidenceEvent>  $events
     * @param  Collection<int, Flashcard>  $linkedCards
     * @return array<string, mixed>
     */
    public function calculateFromEvidence(
        Collection $events,
        Collection $linkedCards,
        ?string $selfConfidence = null,
        ?CarbonImmutable $now = null,
    ): array {
        $now ??= CarbonImmutable::now();
        $cutoff = $now->subDays(90);

        $windowEvents = $events
            ->filter(fn (LearningEvidenceEvent $e) => $e->occurred_at && $e->occurred_at->gte($cutoff))
            ->sortBy('occurred_at')
            ->values();

        $totalEvents = $windowEvents->count();
        $scheduledEvents = $windowEvents->where('is_scheduled', true);
        $assessmentEvents = $windowEvents->where('source_type', LearningEvidenceEvent::SOURCE_ASSESSMENT_ANSWER);
        $recallEvents = $windowEvents->where('source_module', 'flashcard');

        $distinctDays = $windowEvents
            ->map(fn (LearningEvidenceEvent $e) => $e->occurred_at->toDateString())
            ->unique()
            ->count();

        $distinctItems = $windowEvents
            ->map(function (LearningEvidenceEvent $e): string {
                $meta = is_array($e->metadata) ? $e->metadata : [];

                return $e->source_module === 'flashcard' && isset($meta['flashcard_id'])
                    ? 'card:'.$meta['flashcard_id']
                    : $e->source_type.':'.$e->source_id;
            })
            ->unique()
            ->count();

        $lastEvent = $windowEvents->last();
        $lastPracticedAt = $lastEvent?->occurred_at?->toIso8601String();
        $daysSinceLast = $lastEvent?->occurred_at
            ? max(0, (int) $lastEvent->occurred_at->startOfDay()->diffInDays($now->startOfDay(), false))
            : null;

        $attemptStrip = $windowEvents->slice(-14)->values()->map(fn (LearningEvidenceEvent $e) => [
            'rating' => $e->rating,
            'is_positive' => (bool) $e->is_positive,
            'is_scheduled' => (bool) $e->is_scheduled,
            'source_type' => $e->source_type,
            'occurred_at' => $e->occurred_at?->toIso8601String(),
        ])->all();

        $overdueCards = $linkedCards->filter(
            fn (Flashcard $c) => $c->state === 'review' && $c->due_at && $c->due_at->lt($now->startOfDay())
        )->count();
        $relearningCards = $linkedCards->where('state', 'relearning')->count();

        // Hard minimum-evidence gate
        $hasMinEvents = $totalEvents >= self::MIN_EVENTS;
        $hasAnchoredEvidence = $scheduledEvents->count() >= 1 || $assessmentEvents->count() >= 1;
        $hasBreadth = $distinctItems >= 2 || $distinctDays >= 2;

        if (! $hasMinEvents || ! $hasAnchoredEvidence || ! $hasBreadth) {
            $missing = [];
            if (! $hasMinEvents) {
                $needed = self::MIN_EVENTS - $totalEvents;
                $missing[] = "complete {$needed} more ".($needed === 1 ? 'review' : 'reviews');
            }
            if (! $hasAnchoredEvidence) {
                $missing[] = 'include at least 1 scheduled recall review';
            }
            if (! $hasBreadth) {
                $missing[] = 'practice across at least 2 cards or 2 different days';
            }

            return [
                'algorithm_version' => self::ALGORITHM_VERSION,
                'formula_mode' => 'insufficient_data',
                'score' => null,
                'status' => 'insufficient_data',
                'status_label' => self::STATUS_LABELS['insufficient_data'],
                'student_label' => 'Not enough practice yet',
                'explanation' => 'Not enough practice yet to measure mastery — '.implode(' and ', $missing).'.',
                'dimensions' => [
                    'assessment_accuracy' => null,
                    'recall_quality' => null,
                    'consistency' => null,
                    'retention_recency' => null,
                ],
                'evidence' => [
                    'total_events' => $totalEvents,
                    'scheduled_events' => $scheduledEvents->count(),
                    'free_practice_events' => $totalEvents - $scheduledEvents->count(),
                    'assessment_events' => $assessmentEvents->count(),
                    'distinct_days' => $distinctDays,
                    'distinct_items' => $distinctItems,
                    'last_practiced_at' => $lastPracticedAt,
                    'days_since_last' => $daysSinceLast,
                    'overdue_cards' => $overdueCards,
                    'relearning_cards' => $relearningCards,
                ],
                'confidence' => [
                    'self_level' => $selfConfidence,
                    'self_label' => $selfConfidence ? (Reviewer::CONFIDENCE_LABELS[$selfConfidence] ?? $selfConfidence) : null,
                    'divergence' => 'none',
                    'divergence_message' => null,
                ],
                'attempt_strip' => $attemptStrip,
            ];
        }

        // 1. Recall Quality (R) with recency decay, per-card outlier balancing, and free-practice cap
        $recallQuality = $this->computeRecallQuality($recallEvents, $now);

        // 2. Assessment Accuracy (A) when assessment data exists (Mode 2)
        $hasAssessments = $assessmentEvents->count() >= self::MIN_ASSESSMENT_EVENTS_FOR_MODE_2;
        $assessmentAccuracy = $hasAssessments
            ? $this->computeRecencyWeightedAverage($assessmentEvents, $now)
            : null;

        // 3. Consistency (C) — recent positive stability, multi-day check, repeated-lapse penalty
        $consistency = $this->computeConsistency($windowEvents, $distinctDays, $relearningCards);

        // 4. Retention & Recency (S) — SRS maturity (60%) + practice recency decay (40%)
        $retentionRecency = $this->computeRetentionRecency($linkedCards, $daysSinceLast);

        if ($hasAssessments && $assessmentAccuracy !== null) {
            $formulaMode = 'assessment_and_recall';
            $rEffective = $recallQuality ?? $assessmentAccuracy;
            $rawScore = (0.45 * $assessmentAccuracy) + (0.30 * $rEffective) + (0.15 * $consistency) + (0.10 * $retentionRecency);
        } else {
            $formulaMode = 'active_recall';
            $rEffective = $recallQuality ?? 0.0;
            $rawScore = (0.55 * $rEffective) + (0.25 * $consistency) + (0.20 * $retentionRecency);
        }

        $score = max(0, min(100, (int) round($rawScore * 100)));
        $status = $this->classifyScore($score);
        $confidence = $this->evaluateConfidenceDivergence($selfConfidence, $score);

        $explanation = $this->buildExplanation(
            $status,
            $score,
            $totalEvents,
            $distinctDays,
            $daysSinceLast,
            $relearningCards,
            $overdueCards,
            $formulaMode,
        );

        return [
            'algorithm_version' => self::ALGORITHM_VERSION,
            'formula_mode' => $formulaMode,
            'score' => $score,
            'status' => $status,
            'status_label' => self::STATUS_LABELS[$status],
            'student_label' => self::STATUS_LABELS[$status],
            'explanation' => $explanation,
            'dimensions' => [
                'assessment_accuracy' => $assessmentAccuracy !== null ? (int) round($assessmentAccuracy * 100) : null,
                'recall_quality' => $recallQuality !== null ? (int) round($recallQuality * 100) : null,
                'consistency' => (int) round($consistency * 100),
                'retention_recency' => (int) round($retentionRecency * 100),
            ],
            'evidence' => [
                'total_events' => $totalEvents,
                'scheduled_events' => $scheduledEvents->count(),
                'free_practice_events' => $totalEvents - $scheduledEvents->count(),
                'assessment_events' => $assessmentEvents->count(),
                'distinct_days' => $distinctDays,
                'distinct_items' => $distinctItems,
                'last_practiced_at' => $lastPracticedAt,
                'days_since_last' => $daysSinceLast,
                'overdue_cards' => $overdueCards,
                'relearning_cards' => $relearningCards,
            ],
            'confidence' => $confidence,
            'attempt_strip' => $attemptStrip,
        ];
    }

    /**
     * Evaluate mastery for all topics (or a scoped subset) of a user in batched queries (zero N+1),
     * including parent rollups and delta vs previous snapshot.
     *
     * @param  array<int, int>|null  $onlyTopicIds
     * @param  Collection<int, SubjectTopic>|null  $loadedTopicsOut  Optional reference filled with loaded topics so callers avoid re-querying
     * @return array<int, array<string, mixed>> Keyed by subject_topic_id
     */
    public function evaluateAllForUser(
        User $user,
        ?int $subjectId = null,
        bool $includeArchived = false,
        ?CarbonImmutable $now = null,
        bool $includePriorSnapshots = true,
        ?array $onlyTopicIds = null,
        ?Collection &$loadedTopicsOut = null,
        bool $includeReviewers = true,
        ?Collection $preloadedTopics = null,
    ): array {
        $now ??= CarbonImmutable::now();

        $eager = [
            'flashcards' => fn ($q) => $q->active()->select('flashcards.id', 'flashcards.deck_id', 'flashcards.state', 'flashcards.interval_days', 'flashcards.due_at', 'flashcards.lapse_count'),
            'flashcardDecks' => fn ($q) => $q->active()->with([
                'cards' => fn ($cq) => $cq->active()->select('id', 'deck_id', 'state', 'interval_days', 'due_at', 'lapse_count'),
            ]),
        ];
        if ($includeReviewers) {
            $eager[] = 'reviewers:id,title,topic,confidence_level';
        }

        if ($preloadedTopics !== null) {
            $topics = $preloadedTopics->values();
            if ($topics->isNotEmpty()) {
                $topics->load($eager);
            }
        } else {
            $topicsQuery = SubjectTopic::query()
                ->where('user_id', $user->id)
                ->with($eager)
                ->orderBy('subject_id')
                ->orderBy('display_order')
                ->orderBy('name');

            if ($subjectId !== null) {
                $topicsQuery->where('subject_id', $subjectId);
            }
            if ($onlyTopicIds !== null) {
                $topicsQuery->whereIn('id', $onlyTopicIds);
            }
            if (! $includeArchived) {
                $topicsQuery->active()->whereHas('subject', fn ($q) => $q->active());
            }

            /** @var Collection<int, SubjectTopic> $topics */
            $topics = $topicsQuery->get();
        }
        $loadedTopicsOut = $topics;
        if ($topics->isEmpty()) {
            return [];
        }

        $topicIds = $topics->pluck('id')->all();

        $eventsByTopic = LearningEvidenceEvent::query()
            ->where('user_id', $user->id)
            ->whereIn('subject_topic_id', $topicIds)
            ->where('occurred_at', '>=', $now->subDays(90))
            ->orderBy('occurred_at')
            ->get()
            ->groupBy('subject_topic_id');

        // Load latest prior snapshot only when callers need trend deltas
        $priorSnapshots = $includePriorSnapshots
            ? TopicMasterySnapshot::query()
                ->where('user_id', $user->id)
                ->whereIn('subject_topic_id', $topicIds)
                ->where('captured_date', '<', $now->toDateString())
                ->where('captured_date', '>=', $now->subDays(30)->toDateString())
                ->whereNotNull('score')
                ->orderByDesc('captured_date')
                ->get()
                ->groupBy('subject_topic_id')
                ->map(fn (Collection $snaps) => $snaps->first())
            : collect();

        $results = [];
        foreach ($topics as $topic) {
            $linkedCards = $topic->flashcards
                ->concat($topic->flashcardDecks->flatMap->cards)
                ->unique('id')
                ->values();

            $selfConfidence = $includeReviewers
                ? $this->aggregateReviewerConfidence($topic->reviewers)
                : null;
            $eval = $this->calculateFromEvidence(
                $eventsByTopic->get($topic->id, collect()),
                $linkedCards,
                $selfConfidence,
                $now,
            );

            $prior = $priorSnapshots->get($topic->id);
            $eval['previous_score'] = $prior?->score;
            $eval['previous_status'] = $prior?->status;
            $eval['score_delta'] = ($eval['score'] !== null && $prior?->score !== null)
                ? $eval['score'] - $prior->score
                : null;
            $eval['is_rollup'] = false;

            $results[$topic->id] = $eval;
        }

        // Parent rollup: if a parent topic has children with measured mastery and no sufficient direct score of its own
        // (or combines direct + children), compute transparent weighted rollup.
        $childrenByParent = $topics->groupBy('parent_id');
        $topicsById = $topics->keyBy('id');

        $depthOf = function (int $id) use ($topicsById): int {
            $d = 0;
            $cur = $topicsById->get($id);
            $seen = [$id => true];
            while ($cur && $cur->parent_id && ! isset($seen[$cur->parent_id])) {
                $seen[$cur->parent_id] = true;
                $d++;
                $cur = $topicsById->get($cur->parent_id);
            }

            return $d;
        };

        // Process bottom-up so grandchildren roll up to children before parents
        $sortedBottomUp = $topics->sortByDesc(fn (SubjectTopic $t) => $depthOf($t->id));

        foreach ($sortedBottomUp as $topic) {
            $kids = $childrenByParent->get($topic->id, collect());
            if ($kids->isEmpty()) {
                continue;
            }

            $measuredKids = $kids
                ->map(fn (SubjectTopic $k) => $results[$k->id] ?? null)
                ->filter(fn ($r) => $r && $r['score'] !== null);

            if ($measuredKids->isEmpty()) {
                continue;
            }

            $own = $results[$topic->id];
            $totalWeight = 0;
            $weightedSum = 0.0;
            $totalEvidence = $own['evidence']['total_events'];

            if ($own['score'] !== null) {
                $w = max(1, $own['evidence']['total_events']);
                $weightedSum += $own['score'] * $w;
                $totalWeight += $w;
            }

            foreach ($measuredKids as $kr) {
                $w = max(1, $kr['evidence']['total_events']);
                $weightedSum += $kr['score'] * $w;
                $totalWeight += $w;
                $totalEvidence += $kr['evidence']['total_events'];
            }

            $rollupScore = max(0, min(100, (int) round($weightedSum / max(1, $totalWeight))));
            $rollupStatus = $this->classifyScore($rollupScore);

            if ($own['score'] === null) {
                $results[$topic->id]['score'] = $rollupScore;
                $results[$topic->id]['status'] = $rollupStatus;
                $results[$topic->id]['status_label'] = self::STATUS_LABELS[$rollupStatus];
                $results[$topic->id]['student_label'] = self::STATUS_LABELS[$rollupStatus];
                $results[$topic->id]['is_rollup'] = true;
                $results[$topic->id]['evidence']['total_events'] = $totalEvidence;
                $results[$topic->id]['explanation'] = "Combined from {$measuredKids->count()} practiced subtopic(s) ({$totalEvidence} recorded reviews).";
                $prior = $priorSnapshots->get($topic->id);
                $results[$topic->id]['score_delta'] = $prior?->score !== null ? $rollupScore - $prior->score : null;
            }
        }

        return $results;
    }

    /**
     * Evaluate a single topic and return full breakdown + historical snapshots.
     *
     * @return array<string, mixed>
     */
    public function evaluateTopic(User $user, SubjectTopic $topic, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $map = $this->evaluateAllForUser($user, $topic->subject_id, true, $now);
        $eval = $map[$topic->id] ?? $this->calculateFromEvidence(collect(), collect(), null, $now);

        $todayStr = $now->toDateString();
        $evidenceCount = (int) ($eval['evidence']['total_events'] ?? 0);

        $snapshots = TopicMasterySnapshot::query()
            ->where('user_id', $user->id)
            ->where('subject_topic_id', $topic->id)
            ->orderBy('captured_date')
            ->take(30)
            ->get();

        // Ensure today's daily snapshot is synced if reviews occurred mid-session before session completion
        $todaySnap = $snapshots->first(fn (TopicMasterySnapshot $s): bool => $s->captured_date->toDateString() === $todayStr);
        if ($evidenceCount > 0 && ($todaySnap === null || (int) $todaySnap->evidence_count !== $evidenceCount || $todaySnap->score !== $eval['score'])) {
            $timestamp = now();
            TopicMasterySnapshot::upsert(
                [[
                    'user_id' => $user->id,
                    'subject_topic_id' => $topic->id,
                    'captured_date' => $todayStr,
                    'algorithm_version' => self::ALGORITHM_VERSION,
                    'score' => $eval['score'],
                    'status' => $eval['status'],
                    'evidence_count' => $evidenceCount,
                    'dimensions' => json_encode($eval['dimensions']),
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ]],
                ['user_id', 'subject_topic_id', 'captured_date', 'algorithm_version'],
                ['score', 'status', 'evidence_count', 'dimensions', 'updated_at'],
            );

            $snapshots = TopicMasterySnapshot::query()
                ->where('user_id', $user->id)
                ->where('subject_topic_id', $topic->id)
                ->orderBy('captured_date')
                ->take(30)
                ->get();
        }

        $eval['history'] = $snapshots
            ->map(fn (TopicMasterySnapshot $s) => [
                'date' => $s->captured_date->toDateString(),
                'score' => $s->score,
                'status' => $s->status,
                'evidence_count' => (int) $s->evidence_count,
                'algorithm_version' => $s->algorithm_version,
            ])
            ->values()
            ->all();

        return $eval;
    }

    /**
     * Capture or update today's versioned mastery snapshot for affected topics (never overwrites prior dates).
     *
     * @param  array<int, int>  $topicIds
     */
    public function captureSnapshotsForTopics(
        User $user,
        array $topicIds,
        ?CarbonImmutable $now = null,
        ?int $knownSubjectId = null,
    ): void {
        $now ??= CarbonImmutable::now();
        $topicIds = array_values(array_unique(array_map('intval', $topicIds)));
        if ($topicIds === []) {
            return;
        }

        if ($knownSubjectId !== null) {
            $subjectIds = [$knownSubjectId];
            $topicSet = array_flip($topicIds);
        } else {
            $topics = SubjectTopic::query()
                ->where('user_id', $user->id)
                ->whereIn('id', $topicIds)
                ->select('id', 'subject_id', 'parent_id')
                ->get();

            if ($topics->isEmpty()) {
                return;
            }

            $subjectIds = $topics->pluck('subject_id')->unique()->all();
            $topicSet = array_flip($topics->pluck('id')->all());
        }

        $today = $now->toDateString();
        $timestamp = now();
        $upsertRows = [];

        foreach ($subjectIds as $subjectId) {
            // Single query loads the subject's topic hierarchy and reuses those exact models for evaluation
            $allSubjectTopics = SubjectTopic::query()
                ->where('user_id', $user->id)
                ->where('subject_id', $subjectId)
                ->orderBy('display_order')
                ->orderBy('name')
                ->get();
            $byId = $allSubjectTopics->keyBy('id');
            $childrenByParent = $allSubjectTopics->groupBy('parent_id');

            $targets = [];
            foreach ($allSubjectTopics as $t) {
                if (! isset($topicSet[$t->id])) {
                    continue;
                }
                $cur = $t->id;
                $seen = [];
                while ($cur && ! isset($seen[$cur])) {
                    $seen[$cur] = true;
                    $targets[$cur] = true;
                    $cur = $byId->get($cur)?->parent_id;
                }
            }

            if ($targets === []) {
                continue;
            }

            // Collect target nodes plus any descendants needed for parent rollup calculations
            $scopeIds = $targets;
            $queue = array_keys($targets);
            while ($queue !== []) {
                $pid = array_shift($queue);
                foreach ($childrenByParent->get($pid, collect()) as $child) {
                    if (! isset($scopeIds[$child->id])) {
                        $scopeIds[$child->id] = true;
                        $queue[] = $child->id;
                    }
                }
            }

            $scopeTopics = $allSubjectTopics->filter(fn (SubjectTopic $t): bool => isset($scopeIds[$t->id]))->values();
            $evaluated = $this->evaluateAllForUser(
                $user,
                $subjectId,
                true,
                $now,
                false,
                null,
                $loadedTopicsOut,
                false,
                $scopeTopics,
            );

            foreach (array_keys($targets) as $tid) {
                if (! isset($evaluated[$tid])) {
                    continue;
                }
                $ev = $evaluated[$tid];
                $upsertRows[] = [
                    'user_id' => $user->id,
                    'subject_topic_id' => $tid,
                    'captured_date' => $today,
                    'algorithm_version' => self::ALGORITHM_VERSION,
                    'score' => $ev['score'],
                    'status' => $ev['status'],
                    'evidence_count' => $ev['evidence']['total_events'],
                    'dimensions' => json_encode($ev['dimensions']),
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }
        }

        if ($upsertRows !== []) {
            TopicMasterySnapshot::upsert(
                $upsertRows,
                ['user_id', 'subject_topic_id', 'captured_date', 'algorithm_version'],
                ['score', 'status', 'evidence_count', 'dimensions', 'updated_at'],
            );
        }
    }

    public function classifyScore(int $score): string
    {
        return match (true) {
            $score >= 85 => 'strong_retention',
            $score >= 70 => 'proficient',
            $score >= 50 => 'developing',
            default => 'needs_attention',
        };
    }

    /**
     * Compute recall quality (0.0-1.0) balancing per-card performance, recency decay, and scheduled vs free weight cap.
     *
     * @param  Collection<int, LearningEvidenceEvent>  $recallEvents
     */
    private function computeRecallQuality(Collection $recallEvents, CarbonImmutable $now): ?float
    {
        if ($recallEvents->isEmpty()) {
            return null;
        }

        $scheduled = $recallEvents->where('is_scheduled', true);
        $free = $recallEvents->where('is_scheduled', false);

        $schedResult = $this->computeBalancedCardWeightedScore($scheduled, $now);
        $freeResult = $this->computeBalancedCardWeightedScore($free, $now);

        if ($schedResult['weight'] <= 0 && $freeResult['weight'] <= 0) {
            return null;
        }

        if ($schedResult['weight'] <= 0) {
            return $freeResult['score'];
        }

        $freeEffectiveWeight = $freeResult['weight'] * self::FREE_PRACTICE_EVENT_WEIGHT;
        // Cap free-practice contribution to at most 25% of total weight
        $maxFreeWeight = ($schedResult['weight'] * self::FREE_PRACTICE_MAX_SHARE) / (1.0 - self::FREE_PRACTICE_MAX_SHARE);
        $cappedFreeWeight = min($freeEffectiveWeight, $maxFreeWeight);

        $totalWeight = $schedResult['weight'] + $cappedFreeWeight;

        return (($schedResult['score'] * $schedResult['weight']) + ($freeResult['score'] * $cappedFreeWeight)) / max(0.0001, $totalWeight);
    }

    /**
     * Per-card outlier protection: average each card's recency-weighted events first, then average across cards
     * with log-dampened card weight so clicking one easy card 20 times cannot drown out 4 hard cards.
     *
     * @param  Collection<int, LearningEvidenceEvent>  $events
     * @return array{score: float, weight: float}
     */
    private function computeBalancedCardWeightedScore(Collection $events, CarbonImmutable $now): array
    {
        if ($events->isEmpty()) {
            return ['score' => 0.0, 'weight' => 0.0];
        }

        $byCard = $events->groupBy(function (LearningEvidenceEvent $e): string {
            $meta = is_array($e->metadata) ? $e->metadata : [];

            return isset($meta['flashcard_id']) ? (string) $meta['flashcard_id'] : 'ev:'.$e->id;
        });

        $weightedSum = 0.0;
        $totalWeight = 0.0;

        foreach ($byCard as $cardEvents) {
            $cardScore = $this->computeRecencyWeightedAverage($cardEvents, $now);
            // Log-dampened count weight: 1 event = 1.0, 4 events = 2.0, 20 events = 3.04
            $cardWeight = 1.0 + log($cardEvents->count(), 2.718281828) * 0.65;
            $weightedSum += $cardScore * $cardWeight;
            $totalWeight += $cardWeight;
        }

        return [
            'score' => $totalWeight > 0 ? $weightedSum / $totalWeight : 0.0,
            'weight' => $totalWeight,
        ];
    }

    /**
     * @param  Collection<int, LearningEvidenceEvent>  $events
     */
    private function computeRecencyWeightedAverage(Collection $events, CarbonImmutable $now): float
    {
        $lambda = log(2) / self::RECENCY_HALF_LIFE_DAYS;
        $weightedSum = 0.0;
        $totalWeight = 0.0;

        foreach ($events as $e) {
            $ageDays = max(0.0, $e->occurred_at ? $e->occurred_at->diffInHours($now, false) / 24.0 : 0.0);
            $w = exp(-$lambda * $ageDays);
            $weightedSum += ((float) $e->result_score) * $w;
            $totalWeight += $w;
        }

        return $totalWeight > 0 ? $weightedSum / $totalWeight : 0.0;
    }

    /**
     * @param  Collection<int, LearningEvidenceEvent>  $windowEvents
     */
    private function computeConsistency(Collection $windowEvents, int $distinctDays, int $relearningCards): float
    {
        $recent = $windowEvents->slice(-10)->values();
        $positiveRate = $recent->count() > 0
            ? $recent->where('is_positive', true)->count() / $recent->count()
            : 0.0;

        // Count trailing consecutive 'again' or incorrect outcomes
        $trailingFails = 0;
        foreach ($recent->reverse() as $ev) {
            if ($ev->rating === 'again' || $ev->rating === 'incorrect') {
                $trailingFails++;
            } else {
                break;
            }
        }

        $score = $positiveRate;
        $score -= min(0.30, $trailingFails * 0.10);
        $score -= min(0.24, $relearningCards * 0.08);

        if ($distinctDays <= 1) {
            $score = min(0.65, $score);
        }

        return max(0.0, min(1.0, $score));
    }

    /**
     * @param  Collection<int, Flashcard>  $linkedCards
     */
    private function computeRetentionRecency(Collection $linkedCards, ?int $daysSinceLast): float
    {
        $reviewedCards = $linkedCards->filter(fn (Flashcard $c) => $c->state !== 'new');
        if ($reviewedCards->isNotEmpty()) {
            $maturity = $reviewedCards->avg(fn (Flashcard $c) => min(1.0, ((int) $c->interval_days) / self::MATURITY_TARGET_DAYS));
        } else {
            $maturity = 0.35;
        }

        if ($daysSinceLast === null) {
            $recency = 0.35;
        } elseif ($daysSinceLast <= 7) {
            $recency = 1.0;
        } elseif ($daysSinceLast >= 45) {
            $recency = 0.35;
        } else {
            $recency = 1.0 - (($daysSinceLast - 7) / (45 - 7)) * (1.0 - 0.35);
        }

        return max(0.0, min(1.0, (0.60 * $maturity) + (0.40 * $recency)));
    }

    /**
     * @param  Collection<int, Reviewer>  $reviewers
     */
    private function aggregateReviewerConfidence(Collection $reviewers): ?string
    {
        if ($reviewers->isEmpty()) {
            return null;
        }

        $avgRank = $reviewers->avg(fn (Reviewer $r) => self::CONFIDENCE_RANK[$r->confidence_level] ?? 2);

        return match (true) {
            $avgRank >= 3.5 => 'ready',
            $avgRank >= 2.5 => 'can_explain',
            $avgRank >= 1.5 => 'little',
            default => 'not_understood',
        };
    }

    /**
     * @return array{self_level: ?string, self_label: ?string, divergence: string, divergence_message: ?string}
     */
    private function evaluateConfidenceDivergence(?string $selfConfidence, int $score): array
    {
        if ($selfConfidence === null) {
            return [
                'self_level' => null,
                'self_label' => null,
                'divergence' => 'none',
                'divergence_message' => null,
            ];
        }

        $label = Reviewer::CONFIDENCE_LABELS[$selfConfidence] ?? $selfConfidence;
        $highConfidence = in_array($selfConfidence, ['can_explain', 'ready'], true);
        $lowConfidence = in_array($selfConfidence, ['not_understood', 'little'], true);

        if ($highConfidence && $score < 60) {
            return [
                'self_level' => $selfConfidence,
                'self_label' => $label,
                'divergence' => 'overconfident',
                'divergence_message' => 'Your confidence is higher than your recent results.',
            ];
        }

        if ($lowConfidence && $score >= 75) {
            return [
                'self_level' => $selfConfidence,
                'self_label' => $label,
                'divergence' => 'underconfident',
                'divergence_message' => 'Your recent practice is stronger than your confidence rating.',
            ];
        }

        return [
            'self_level' => $selfConfidence,
            'self_label' => $label,
            'divergence' => 'aligned',
            'divergence_message' => null,
        ];
    }

    private function buildExplanation(
        string $status,
        int $score,
        int $totalEvents,
        int $distinctDays,
        ?int $daysSinceLast,
        int $relearningCards,
        int $overdueCards,
        string $formulaMode,
    ): string {
        $sourceNote = $formulaMode === 'assessment_and_recall'
            ? "{$totalEvents} practice & recall records across {$distinctDays} day(s)"
            : "{$totalEvents} recall reviews across {$distinctDays} day(s)";

        $notes = [];
        if ($relearningCards > 0) {
            $notes[] = "{$relearningCards} card(s) currently need relearning";
        }
        if ($overdueCards > 0) {
            $notes[] = "{$overdueCards} scheduled card(s) overdue";
        }
        if ($daysSinceLast !== null && $daysSinceLast > 14) {
            $notes[] = "last practiced {$daysSinceLast} days ago";
        }

        $base = match ($status) {
            'strong_retention' => "Strong Retention ({$score}%) from {$sourceNote}.",
            'proficient' => "Proficient ({$score}%) from {$sourceNote}.",
            'developing' => "Developing ({$score}%) from {$sourceNote}.",
            default => "Needs Attention ({$score}%) from {$sourceNote}.",
        };

        return $notes !== [] ? $base.' Note: '.implode(', ', $notes).'.' : $base;
    }
}
