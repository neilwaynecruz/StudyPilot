<?php

namespace Tests\Unit;

use App\Models\Flashcard;
use App\Services\SpacedRepetitionService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class SpacedRepetitionServiceTest extends TestCase
{
    public function test_new_card_transitions_for_all_ratings(): void
    {
        $srs = new SpacedRepetitionService;
        $now = CarbonImmutable::parse('2026-12-24 14:00:00', 'Asia/Manila');

        $card = new Flashcard(['state' => 'new', 'interval_days' => 0, 'learning_step' => 0, 'repetition_count' => 0, 'lapse_count' => 0]);

        $again = $srs->calculate($card, 'again', $now);
        $this->assertSame('learning', $again['state']);
        $this->assertSame(0, $again['learning_step']);
        $this->assertSame('2026-12-24 14:01:00', $again['due_at']->format('Y-m-d H:i:s'));

        $hard = $srs->calculate($card, 'hard', $now);
        $this->assertSame('learning', $hard['state']);
        $this->assertSame('2026-12-24 14:05:00', $hard['due_at']->format('Y-m-d H:i:s'));

        $good = $srs->calculate($card, 'good', $now);
        $this->assertSame('learning', $good['state']);
        $this->assertSame(1, $good['learning_step']);
        $this->assertSame('2026-12-24 14:10:00', $good['due_at']->format('Y-m-d H:i:s'));

        $easy = $srs->calculate($card, 'easy', $now);
        $this->assertSame('review', $easy['state']);
        $this->assertSame(3, $easy['interval_days']);
        $this->assertSame('2026-12-27 00:00:00', $easy['due_at']->format('Y-m-d H:i:s'));
    }

    public function test_learning_graduation_and_relearning(): void
    {
        $srs = new SpacedRepetitionService;
        $now = CarbonImmutable::parse('2026-12-24 23:55:00', 'Asia/Manila');

        // Step 1 + good graduates to review (1 day anchored to next midnight)
        $learning = new Flashcard(['state' => 'learning', 'interval_days' => 0, 'learning_step' => 1, 'repetition_count' => 1, 'lapse_count' => 0]);
        $grad = $srs->calculate($learning, 'good', $now);
        $this->assertSame('review', $grad['state']);
        $this->assertSame(1, $grad['interval_days']);
        $this->assertSame('2026-12-25 00:00:00', $grad['due_at']->format('Y-m-d H:i:s'));

        // Graduated card + again lapses to relearning and increments lapse_count
        $review = new Flashcard(['state' => 'review', 'interval_days' => 14, 'learning_step' => 0, 'repetition_count' => 4, 'lapse_count' => 1]);
        $lapse = $srs->calculate($review, 'again', $now);
        $this->assertSame('relearning', $lapse['state']);
        $this->assertSame(2, $lapse['lapse_count']);
        $this->assertSame(0, $lapse['interval_days']);

        // Relearning + good re-graduates to 1 day
        $relearning = new Flashcard(['state' => 'relearning', 'interval_days' => 0, 'learning_step' => 0, 'repetition_count' => 5, 'lapse_count' => 2]);
        $regrad = $srs->calculate($relearning, 'good', $now);
        $this->assertSame('review', $regrad['state']);
        $this->assertSame(1, $regrad['interval_days']);
    }

    public function test_review_ladder_bounds_and_late_review_anchoring(): void
    {
        $srs = new SpacedRepetitionService;
        $now = CarbonImmutable::parse('2026-12-24 10:00:00', 'Asia/Manila');

        $card7 = new Flashcard(['state' => 'review', 'interval_days' => 7, 'repetition_count' => 3, 'lapse_count' => 0]);
        $good = $srs->calculate($card7, 'good', $now);
        $this->assertSame(14, $good['interval_days']);
        // Anchored to today (Dec 24 + 14d), never past due date
        $this->assertSame('2027-01-07 00:00:00', $good['due_at']->format('Y-m-d H:i:s'));

        $easy = $srs->calculate($card7, 'easy', $now);
        $this->assertSame(30, $easy['interval_days']);

        $hard = $srs->calculate($card7, 'hard', $now);
        $this->assertSame(8, $hard['interval_days']);

        // Upper cap at 90 days
        $card90 = new Flashcard(['state' => 'review', 'interval_days' => 90, 'repetition_count' => 10, 'lapse_count' => 0]);
        $this->assertSame(90, $srs->calculate($card90, 'easy', $now)['interval_days']);
        $this->assertSame(90, $srs->calculate($card90, 'hard', $now)['interval_days']);
    }
}
