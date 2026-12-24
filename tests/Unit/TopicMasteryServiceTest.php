<?php

namespace Tests\Unit;

use App\Models\Flashcard;
use App\Models\LearningEvidenceEvent;
use App\Services\TopicMasteryService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class TopicMasteryServiceTest extends TestCase
{
    private function makeEvent(array $overrides = []): LearningEvidenceEvent
    {
        $ev = new LearningEvidenceEvent;
        $ev->id = $overrides['id'] ?? random_int(1, 999999);
        $ev->source_module = $overrides['source_module'] ?? 'flashcard';
        $ev->source_type = $overrides['source_type'] ?? LearningEvidenceEvent::SOURCE_FLASHCARD_SCHEDULED;
        $ev->source_id = $overrides['source_id'] ?? $ev->id;
        $ev->result_score = $overrides['result_score'] ?? 0.85;
        $ev->is_positive = $overrides['is_positive'] ?? true;
        $ev->is_scheduled = $overrides['is_scheduled'] ?? true;
        $ev->rating = $overrides['rating'] ?? 'good';
        $ev->occurred_at = $overrides['occurred_at'] ?? CarbonImmutable::parse('2026-12-20 10:00:00');
        $ev->metadata = $overrides['metadata'] ?? ['flashcard_id' => 1];

        return $ev;
    }

    private function makeCard(int $id, string $state = 'review', int $intervalDays = 14): Flashcard
    {
        $c = new Flashcard;
        $c->id = $id;
        $c->state = $state;
        $c->interval_days = $intervalDays;

        return $c;
    }

    public function test_enforces_minimum_evidence_threshold_and_never_shows_100_on_insufficient_data(): void
    {
        $service = new TopicMasteryService;
        $now = CarbonImmutable::parse('2026-12-24 12:00:00');

        // Only 2 events -> Insufficient Data
        $events = collect([
            $this->makeEvent(['result_score' => 1.0, 'rating' => 'easy', 'metadata' => ['flashcard_id' => 1], 'occurred_at' => $now->subDays(2)]),
            $this->makeEvent(['result_score' => 1.0, 'rating' => 'easy', 'metadata' => ['flashcard_id' => 2], 'occurred_at' => $now->subDay()]),
        ]);

        $res = $service->calculateFromEvidence($events, collect([$this->makeCard(1), $this->makeCard(2)]), 'ready', $now);

        $this->assertNull($res['score']);
        $this->assertSame('insufficient_data', $res['status']);
        $this->assertSame('mastery-v1', $res['algorithm_version']);
    }

    public function test_free_practice_alone_never_unlocks_mastery_and_is_capped_when_combined(): void
    {
        $service = new TopicMasteryService;
        $now = CarbonImmutable::parse('2026-12-24 12:00:00');

        // 5 free-practice Easy ratings, 0 scheduled reviews -> Insufficient Data
        $freeOnly = collect();
        for ($i = 1; $i <= 5; $i++) {
            $freeOnly->push($this->makeEvent([
                'source_type' => LearningEvidenceEvent::SOURCE_FLASHCARD_FREE,
                'is_scheduled' => false,
                'result_score' => 1.0,
                'rating' => 'easy',
                'metadata' => ['flashcard_id' => $i],
                'occurred_at' => $now->subDays($i),
            ]));
        }

        $resFree = $service->calculateFromEvidence($freeOnly, collect(), null, $now);
        $this->assertNull($resFree['score']);
        $this->assertSame('insufficient_data', $resFree['status']);

        // 3 struggling scheduled reviews (Again) + 10 Easy free-practice clicks -> Free practice capped at 25%, score stays low
        $mixed = collect([
            $this->makeEvent(['is_scheduled' => true, 'result_score' => 0.0, 'is_positive' => false, 'rating' => 'again', 'metadata' => ['flashcard_id' => 1], 'occurred_at' => $now->subDays(3)]),
            $this->makeEvent(['is_scheduled' => true, 'result_score' => 0.0, 'is_positive' => false, 'rating' => 'again', 'metadata' => ['flashcard_id' => 2], 'occurred_at' => $now->subDays(2)]),
            $this->makeEvent(['is_scheduled' => true, 'result_score' => 0.45, 'is_positive' => false, 'rating' => 'hard', 'metadata' => ['flashcard_id' => 3], 'occurred_at' => $now->subDay()]),
        ]);
        for ($i = 1; $i <= 10; $i++) {
            $mixed->push($this->makeEvent([
                'source_type' => LearningEvidenceEvent::SOURCE_FLASHCARD_FREE,
                'is_scheduled' => false,
                'result_score' => 1.0,
                'is_positive' => true,
                'rating' => 'easy',
                'metadata' => ['flashcard_id' => 10 + $i],
                'occurred_at' => $now->subHours($i),
            ]));
        }

        $cards = collect([
            $this->makeCard(1, 'relearning', 0),
            $this->makeCard(2, 'relearning', 0),
            $this->makeCard(3, 'review', 1),
        ]);
        $resMixed = $service->calculateFromEvidence($mixed, $cards, 'ready', $now);

        $this->assertNotNull($resMixed['score']);
        $this->assertLessThan(60, $resMixed['score']);
        $this->assertSame('overconfident', $resMixed['confidence']['divergence']);
    }

    public function test_strong_multi_day_scheduled_recall_reaches_strong_retention_and_separates_confidence(): void
    {
        $service = new TopicMasteryService;
        $now = CarbonImmutable::parse('2026-12-24 12:00:00');

        $events = collect([
            $this->makeEvent(['result_score' => 1.0, 'rating' => 'easy', 'metadata' => ['flashcard_id' => 1], 'occurred_at' => $now->subDays(6)]),
            $this->makeEvent(['result_score' => 0.85, 'rating' => 'good', 'metadata' => ['flashcard_id' => 2], 'occurred_at' => $now->subDays(4)]),
            $this->makeEvent(['result_score' => 1.0, 'rating' => 'easy', 'metadata' => ['flashcard_id' => 3], 'occurred_at' => $now->subDays(2)]),
            $this->makeEvent(['result_score' => 1.0, 'rating' => 'easy', 'metadata' => ['flashcard_id' => 1], 'occurred_at' => $now->subDay()]),
        ]);

        $cards = collect([
            $this->makeCard(1, 'review', 30),
            $this->makeCard(2, 'review', 14),
            $this->makeCard(3, 'review', 14),
        ]);

        // Self confidence is low ('not_understood') — must NOT pull down score, should flag underconfident
        $res = $service->calculateFromEvidence($events, $cards, 'not_understood', $now);

        $this->assertGreaterThanOrEqual(85, $res['score']);
        $this->assertSame('strong_retention', $res['status']);
        $this->assertSame('active_recall', $res['formula_mode']);
        $this->assertSame('underconfident', $res['confidence']['divergence']);
    }

    public function test_recency_decay_and_mode_2_assessment_formula(): void
    {
        $service = new TopicMasteryService;
        $now = CarbonImmutable::parse('2026-12-24 12:00:00');

        // Stale evidence (40 days old) scores noticeably lower than fresh evidence
        $freshEvents = collect([
            $this->makeEvent(['result_score' => 0.85, 'rating' => 'good', 'metadata' => ['flashcard_id' => 1], 'occurred_at' => $now->subDays(3)]),
            $this->makeEvent(['result_score' => 0.85, 'rating' => 'good', 'metadata' => ['flashcard_id' => 2], 'occurred_at' => $now->subDays(2)]),
            $this->makeEvent(['result_score' => 0.85, 'rating' => 'good', 'metadata' => ['flashcard_id' => 3], 'occurred_at' => $now->subDay()]),
        ]);
        $staleEvents = collect([
            $this->makeEvent(['result_score' => 0.85, 'rating' => 'good', 'metadata' => ['flashcard_id' => 1], 'occurred_at' => $now->subDays(43)]),
            $this->makeEvent(['result_score' => 0.85, 'rating' => 'good', 'metadata' => ['flashcard_id' => 2], 'occurred_at' => $now->subDays(42)]),
            $this->makeEvent(['result_score' => 0.85, 'rating' => 'good', 'metadata' => ['flashcard_id' => 3], 'occurred_at' => $now->subDays(40)]),
        ]);
        $cards = collect([$this->makeCard(1, 'review', 7), $this->makeCard(2, 'review', 7), $this->makeCard(3, 'review', 7)]);

        $freshRes = $service->calculateFromEvidence($freshEvents, $cards, null, $now);
        $staleRes = $service->calculateFromEvidence($staleEvents, $cards, null, $now);
        $this->assertGreaterThan($staleRes['score'], $freshRes['score']);

        // Mode 2 activates cleanly when >= 3 assessment answers exist (0.45A + 0.30R + 0.15C + 0.10S)
        $mode2Events = $freshEvents->concat([
            $this->makeEvent(['source_module' => 'assessment', 'source_type' => LearningEvidenceEvent::SOURCE_ASSESSMENT_ANSWER, 'result_score' => 0.0, 'is_positive' => false, 'rating' => 'incorrect', 'occurred_at' => $now->subHours(5)]),
            $this->makeEvent(['source_module' => 'assessment', 'source_type' => LearningEvidenceEvent::SOURCE_ASSESSMENT_ANSWER, 'result_score' => 0.0, 'is_positive' => false, 'rating' => 'incorrect', 'occurred_at' => $now->subHours(4)]),
            $this->makeEvent(['source_module' => 'assessment', 'source_type' => LearningEvidenceEvent::SOURCE_ASSESSMENT_ANSWER, 'result_score' => 0.0, 'is_positive' => false, 'rating' => 'incorrect', 'occurred_at' => $now->subHours(3)]),
        ]);
        $mode2Res = $service->calculateFromEvidence($mode2Events, $cards, null, $now);
        $this->assertSame('assessment_and_recall', $mode2Res['formula_mode']);
        $this->assertSame(0, $mode2Res['dimensions']['assessment_accuracy']);
        $this->assertLessThan(50, $mode2Res['score']);
    }
}
