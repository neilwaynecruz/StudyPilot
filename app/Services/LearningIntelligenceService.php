<?php

namespace App\Services;

use App\Models\LearningEvidenceEvent;
use App\Models\Subject;
use App\Models\Task;
use App\Models\TopicMasterySnapshot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Composes the Learning Intelligence workspace payload from TopicMasteryService,
 * SubjectTopicService, and KnowledgeGapService in batched queries (zero N+1).
 */
final class LearningIntelligenceService
{
    public function __construct(
        private readonly SubjectTopicService $topicService,
        private readonly TopicMasteryService $masteryService,
        private readonly KnowledgeGapService $gapService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function buildForUser(User $user, ?int $subjectId = null, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        $subjectsQuery = $user->subjects()->active()->orderBy('name');
        $allActiveSubjects = $subjectsQuery->get(['id', 'name', 'code', 'color', 'difficulty_level']);

        $scopedSubjects = $subjectId !== null
            ? $allActiveSubjects->where('id', $subjectId)->values()
            : $allActiveSubjects;

        $loadedTopics = null;
        $masteryMap = $this->masteryService->evaluateAllForUser($user, $subjectId, false, $now, true, null, $loadedTopics);
        $gapData = $this->gapService->analyzeForUser($user, $subjectId, $now, $masteryMap, null, $loadedTopics, $scopedSubjects);

        $subjectBreakdowns = [];
        $totalTopics = 0;
        $measuredTopics = 0;
        $proficientOrStrong = 0;
        $needsAttentionCount = 0;
        $insufficientCount = 0;
        $subjectsWithEvidence = 0;

        foreach ($scopedSubjects as $subject) {
            /** @var Subject $subject */
            $treePayload = $this->topicService->forSubject($user, $subject, false);

            $attachMastery = function (array $nodes) use (&$attachMastery, $masteryMap): array {
                return array_map(function (array $node) use (&$attachMastery, $masteryMap): array {
                    $node['mastery'] = $masteryMap[$node['id']] ?? null;
                    if (! empty($node['children'])) {
                        $node['children'] = $attachMastery($node['children']);
                    }

                    return $node;
                }, $nodes);
            };

            $tree = $attachMastery($treePayload['tree']);
            $flat = array_map(function (array $t) use ($masteryMap): array {
                $t['mastery'] = $masteryMap[$t['id']] ?? null;

                return $t;
            }, $treePayload['flat']);

            $subMeasured = 0;
            $subProficient = 0;
            $subNeedsAttention = 0;
            $scoreSum = 0;

            foreach ($flat as $t) {
                $totalTopics++;
                $m = $t['mastery'];
                if ($m && $m['score'] !== null) {
                    $measuredTopics++;
                    $subMeasured++;
                    $scoreSum += $m['score'];
                    if (in_array($m['status'], ['proficient', 'strong_retention'], true)) {
                        $proficientOrStrong++;
                        $subProficient++;
                    } elseif ($m['status'] === 'needs_attention') {
                        $needsAttentionCount++;
                        $subNeedsAttention++;
                    }
                } else {
                    $insufficientCount++;
                }
            }

            if ($subMeasured > 0) {
                $subjectsWithEvidence++;
            }

            $avgScore = $subMeasured > 0 ? (int) round($scoreSum / $subMeasured) : null;

            $subjectBreakdowns[] = [
                'id' => $subject->id,
                'name' => $subject->name,
                'code' => $subject->code,
                'color' => $subject->color,
                'difficulty_level' => $subject->difficulty_level,
                'total_topics' => count($flat),
                'measured_topics' => $subMeasured,
                'proficient_topics' => $subProficient,
                'needs_attention_topics' => $subNeedsAttention,
                'average_score' => $avgScore,
                'average_status' => $avgScore !== null ? $this->masteryService->classifyScore($avgScore) : 'insufficient_data',
                'tree' => $tree,
                'flat_topics' => $flat,
            ];
        }

        // 30-day measured mastery trend (daily average score across snapshots captured that day)
        $trendQuery = TopicMasterySnapshot::query()
            ->where('user_id', $user->id)
            ->where('captured_date', '>=', $now->subDays(29)->toDateString())
            ->whereNotNull('score')
            ->whereHas('topic', function ($q) use ($subjectId): void {
                $q->whereNull('archived_at');
                if ($subjectId !== null) {
                    $q->where('subject_id', $subjectId);
                }
            })
            ->orderBy('captured_date');

        $snapshotsByDate = $trendQuery->get()->groupBy(fn ($s) => $s->captured_date->toDateString());
        $masteryTrend = [];
        foreach ($snapshotsByDate as $dateStr => $snaps) {
            $masteryTrend[] = [
                'date' => $dateStr,
                'label' => CarbonImmutable::parse($dateStr)->format('M j'),
                'average_score' => (int) round($snaps->avg('score')),
                'topics_measured' => $snaps->count(),
            ];
        }

        // Recent demonstrated learning evidence feed (last 12 events)
        $recentEventsQuery = LearningEvidenceEvent::query()
            ->with(['topic:id,name', 'subject:id,code,color'])
            ->where('user_id', $user->id)
            ->orderByDesc('occurred_at')
            ->take(12);

        if ($subjectId !== null) {
            $recentEventsQuery->where('subject_id', $subjectId);
        }

        $recentEvidence = $recentEventsQuery->get()->map(fn (LearningEvidenceEvent $ev) => [
            'id' => $ev->id,
            'topic_id' => $ev->subject_topic_id,
            'topic_name' => $ev->topic?->name,
            'subject_code' => $ev->subject?->code,
            'subject_color' => $ev->subject?->color,
            'source_type' => $ev->source_type,
            'is_scheduled' => (bool) $ev->is_scheduled,
            'rating' => $ev->rating,
            'is_positive' => (bool) $ev->is_positive,
            'result_score' => (int) round(((float) $ev->result_score) * 100),
            'occurred_at' => $ev->occurred_at?->toIso8601String(),
        ])->values()->all();

        $coveragePercent = $measuredTopics > 0
            ? (int) round(($proficientOrStrong / $measuredTopics) * 100)
            : null;

        return [
            'algorithm_version' => TopicMasteryService::ALGORITHM_VERSION,
            'disclaimer' => 'Topic mastery indicators summarize your recorded practice performance using transparent rules. They are not formal test grades or scientifically validated measures of knowledge.',
            'subjects_filter' => $allActiveSubjects->map(fn ($s) => [
                'id' => $s->id,
                'code' => $s->code,
                'name' => $s->name,
                'color' => $s->color,
            ])->values()->all(),
            'overview' => [
                'total_subjects' => $scopedSubjects->count(),
                'subjects_with_evidence' => $subjectsWithEvidence,
                'total_topics' => $totalTopics,
                'measured_topics' => $measuredTopics,
                'proficient_or_strong' => $proficientOrStrong,
                'topics_needing_attention' => count($gapData['gaps']),
                'topics_improving' => count($gapData['improving_topics']),
                'topics_insufficient_data' => $insufficientCount,
                'proficient_coverage_percent' => $coveragePercent,
            ],
            'top_insight' => $gapData['recommendations'][0] ?? null,
            'subjects' => $subjectBreakdowns,
            'gaps' => $gapData['gaps'],
            'confidence_divergences' => $gapData['confidence_divergences'],
            'improving_topics' => $gapData['improving_topics'],
            'insufficient_topics' => $gapData['insufficient_topics'],
            'recommendations' => $gapData['recommendations'],
            'gap_counts' => $gapData['counts'],
            'mastery_trend' => $masteryTrend,
            'recent_evidence' => $recentEvidence,
        ];
    }

    /**
     * Compact summary for Dashboard, Subjects list, and Analytics (zero duplicate walls).
     *
     * @param  Collection<int, Task>|null  $preloadedUpcomingExams
     * @param  Collection<int, Subject>|null  $preloadedSubjects
     * @return array<string, mixed>
     */
    public function compactSummaryForUser(
        User $user,
        ?CarbonImmutable $now = null,
        ?Collection $preloadedUpcomingExams = null,
        ?Collection $preloadedSubjects = null,
    ): array {
        $now ??= CarbonImmutable::now();
        $loadedTopics = null;
        $masteryMap = $this->masteryService->evaluateAllForUser($user, null, false, $now, true, null, $loadedTopics);
        $totalTopics = count($masteryMap);

        if ($totalTopics === 0) {
            return [
                'total_topics' => 0,
                'measured_topics' => 0,
                'proficient_or_strong' => 0,
                'topics_needing_attention' => 0,
                'top_gap' => null,
                'top_improving' => null,
            ];
        }

        $gapData = $this->gapService->analyzeForUser(
            $user,
            null,
            $now,
            $masteryMap,
            $preloadedUpcomingExams,
            $loadedTopics,
            $preloadedSubjects,
            false,
        );

        $measured = 0;
        $proficient = 0;
        foreach ($masteryMap as $m) {
            if ($m['score'] !== null) {
                $measured++;
                if (in_array($m['status'], ['proficient', 'strong_retention'], true)) {
                    $proficient++;
                }
            }
        }

        return [
            'total_topics' => $totalTopics,
            'measured_topics' => $measured,
            'proficient_or_strong' => $proficient,
            'topics_needing_attention' => count($gapData['gaps']),
            'top_gap' => $gapData['gaps'][0] ?? null,
            'top_improving' => $gapData['improving_topics'][0] ?? null,
        ];
    }
}
