<?php

namespace Tests\Feature;

use App\Models\Flashcard;
use App\Models\FlashcardDeck;
use App\Models\LearningEvidenceEvent;
use App\Models\Reviewer;
use App\Models\Subject;
use App\Models\SubjectTopic;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class KnowledgeGapsPhase11DTest extends TestCase
{
    use RefreshDatabase;

    public function test_classifies_gaps_honestly_and_respects_resource_availability_and_lifecycle(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($user);

        $subject = Subject::create([
            'user_id' => $user->id,
            'name' => 'Networking',
            'code' => 'IT304',
            'difficulty_level' => 'Hard',
            'color' => '#226853',
            'semester' => '1st Semester 2026',
        ]);

        // 1. Repeated difficulty topic WITH linked flashcards -> should recommend practicing flashcards
        $strugglingTopic = SubjectTopic::create([
            'user_id' => $user->id,
            'subject_id' => $subject->id,
            'name' => 'Subnetting',
        ]);
        $deck = FlashcardDeck::create(['user_id' => $user->id, 'subject_id' => $subject->id, 'name' => 'Net Deck']);
        $c1 = Flashcard::create(['user_id' => $user->id, 'deck_id' => $deck->id, 'front' => 'Q1', 'back' => 'A1', 'state' => 'relearning']);
        $c2 = Flashcard::create(['user_id' => $user->id, 'deck_id' => $deck->id, 'front' => 'Q2', 'back' => 'A2', 'state' => 'relearning']);
        $strugglingTopic->flashcards()->sync([$c1->id, $c2->id]);

        // Add high-confidence reviewer to trigger overconfidence divergence too
        $rev = Reviewer::create([
            'user_id' => $user->id,
            'subject_id' => $subject->id,
            'title' => 'Subnetting Sheet',
            'topic' => 'Subnetting',
            'confidence_level' => 'ready',
        ]);
        $strugglingTopic->reviewers()->sync([$rev->id]);

        $now = CarbonImmutable::now();
        foreach ([
            [$c1->id, 0.0, false, 'again', 3],
            [$c2->id, 0.0, false, 'again', 2],
            [$c1->id, 0.0, false, 'again', 1],
        ] as $idx => [$cardId, $score, $pos, $rating, $daysAgo]) {
            LearningEvidenceEvent::create([
                'user_id' => $user->id,
                'subject_id' => $subject->id,
                'subject_topic_id' => $strugglingTopic->id,
                'source_module' => 'flashcard',
                'source_type' => LearningEvidenceEvent::SOURCE_FLASHCARD_SCHEDULED,
                'source_id' => 100 + $idx,
                'result_score' => $score,
                'is_positive' => $pos,
                'is_scheduled' => true,
                'rating' => $rating,
                'occurred_at' => $now->subDays($daysAgo),
                'metadata' => ['flashcard_id' => $cardId],
            ]);
        }

        // 2. Unpracticed topic (0 events) -> must classify as insufficient_practice, NOT a weak gap
        $emptyTopic = SubjectTopic::create([
            'user_id' => $user->id,
            'subject_id' => $subject->id,
            'name' => 'IPv6 Headers',
        ]);

        // 3. Outdated topic (practiced 20 days ago, NO flashcards, only a reviewer -> must point to reviewer!)
        $staleTopic = SubjectTopic::create([
            'user_id' => $user->id,
            'subject_id' => $subject->id,
            'name' => 'OSI Model',
        ]);
        $osiRev = Reviewer::create([
            'user_id' => $user->id,
            'subject_id' => $subject->id,
            'title' => 'OSI Layers Notes',
            'topic' => 'OSI Model',
            'confidence_level' => 'can_explain',
        ]);
        $staleTopic->reviewers()->sync([$osiRev->id]);
        for ($i = 0; $i < 3; $i++) {
            LearningEvidenceEvent::create([
                'user_id' => $user->id,
                'subject_id' => $subject->id,
                'subject_topic_id' => $staleTopic->id,
                'source_module' => 'flashcard',
                'source_type' => LearningEvidenceEvent::SOURCE_FLASHCARD_SCHEDULED,
                'source_id' => 200 + $i,
                'result_score' => 0.85,
                'is_positive' => true,
                'is_scheduled' => true,
                'rating' => 'good',
                'occurred_at' => $now->subDays(22 - $i),
                'metadata' => ['flashcard_id' => 900 + $i],
            ]);
        }

        // Upcoming exam boosts urgency
        Task::create([
            'user_id' => $user->id,
            'subject_id' => $subject->id,
            'title' => 'Networking Midterm Exam',
            'task_type' => 'Exam',
            'priority' => 'High',
            'difficulty' => 'Hard',
            'due_date' => $now->addDays(5)->toDateString(),
            'status' => 'Pending',
            'progress' => 20,
        ]);

        $data = $this->getJson('/api/learning-intelligence/gaps')->assertOk()->json('data');

        // Repeated difficulty comes first, links to topic flashcards, and flags overconfidence
        $this->assertNotEmpty($data['gaps']);
        $topGap = $data['gaps'][0];
        $this->assertSame($strugglingTopic->id, $topGap['topic_id']);
        $this->assertSame('repeated_difficulty', $topGap['classification']);
        $this->assertStringContainsString("topic_id={$strugglingTopic->id}", $topGap['action_url']);
        $this->assertCount(1, $data['confidence_divergences']);

        // Unpracticed topic is separated under insufficient_topics, not gaps
        $gapIds = array_column($data['gaps'], 'topic_id');
        $insuffIds = array_column($data['insufficient_topics'], 'topic_id');
        $this->assertNotContains($emptyTopic->id, $gapIds);
        $this->assertContains($emptyTopic->id, $insuffIds);

        // Stale topic with only a reviewer recommends the reviewer URL, never nonexistent flashcards
        $staleGap = collect($data['gaps'])->firstWhere('topic_id', $staleTopic->id);
        $this->assertNotNull($staleGap);
        $this->assertSame('review_recommended', $staleGap['classification']);
        $this->assertSame("/reviewers?topic_id={$staleTopic->id}", $staleGap['action_url']);

        // Centralized /api/recommendations merges topic recommendation without duplicating
        $centralRecs = $this->getJson('/api/recommendations')->assertOk()->json('data');
        $keys = array_column($centralRecs, 'recommendation_key');
        $this->assertSame(count($keys), count(array_unique($keys)));
        $this->assertContains($topGap['recommendation_key'], $keys);

        // Dismissing a non-imminent recommendation hides it from /api/recommendations cleanly
        $staleRecKey = $staleGap['recommendation_key'];
        $this->postJson('/api/recommendations/state', [
            'recommendation_key' => $staleRecKey,
            'status' => 'dismissed',
        ])->assertOk()->assertJsonPath('data.status', 'dismissed');

        $afterDismiss = $this->getJson('/api/learning-intelligence/gaps')->assertOk()->json('data.recommendations');
        $this->assertNotContains($staleRecKey, array_column($afterDismiss, 'recommendation_key'));

        // Cross-user isolation: Bob sees zero of Alice's gaps
        Sanctum::actingAs($other);
        $bobGaps = $this->getJson('/api/learning-intelligence/gaps')->assertOk()->json('data.gaps');
        $this->assertCount(0, $bobGaps);
    }
}
