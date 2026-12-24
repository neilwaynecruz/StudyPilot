<?php

namespace Tests\Feature;

use App\Models\Flashcard;
use App\Models\FlashcardDeck;
use App\Models\LearningEvidenceEvent;
use App\Models\Subject;
use App\Models\SubjectTopic;
use App\Models\TopicMasterySnapshot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LearningIntelligencePhase11CTest extends TestCase
{
    use RefreshDatabase;

    public function test_flashcard_reviews_emit_idempotent_evidence_capture_snapshots_and_guard_deletion(): void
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

        $parent = SubjectTopic::create([
            'user_id' => $user->id,
            'subject_id' => $subject->id,
            'name' => 'Networking Fundamentals',
        ]);

        $topic = SubjectTopic::create([
            'user_id' => $user->id,
            'subject_id' => $subject->id,
            'parent_id' => $parent->id,
            'name' => 'Subnetting',
        ]);

        $deck = FlashcardDeck::create([
            'user_id' => $user->id,
            'subject_id' => $subject->id,
            'name' => 'Subnetting Drills',
        ]);
        $deck->subjectTopics()->sync([$topic->id]);

        $cards = [];
        for ($i = 1; $i <= 3; $i++) {
            $cards[] = Flashcard::create([
                'user_id' => $user->id,
                'deck_id' => $deck->id,
                'front' => "Question {$i}",
                'back' => "Answer {$i}",
            ]);
        }

        // Start scheduled review session and submit 3 reviews (plus 1 duplicate idempotency retry)
        $sessionId = $this->postJson('/api/reviews/sessions', [
            'mode' => 'scheduled',
            'deck_id' => $deck->id,
        ])->assertCreated()->json('session.id');

        foreach ($cards as $idx => $card) {
            $key = "phase11c-key-{$idx}";
            $this->postJson("/api/reviews/sessions/{$sessionId}/submit", [
                'flashcard_id' => $card->id,
                'rating' => 'easy',
                'idempotency_key' => $key,
            ])->assertOk()->assertJsonPath('duplicate', false);

            // Re-submitting same idempotency_key must NOT duplicate evidence events
            $this->postJson("/api/reviews/sessions/{$sessionId}/submit", [
                'flashcard_id' => $card->id,
                'rating' => 'easy',
                'idempotency_key' => $key,
            ])->assertOk()->assertJsonPath('duplicate', true);
        }

        $this->assertSame(3, LearningEvidenceEvent::where('user_id', $user->id)->where('subject_topic_id', $topic->id)->count());

        // Mastery endpoint returns valid score, algorithm version, and daily snapshot for both child & parent rollup
        $mastery = $this->getJson("/api/topics/{$topic->id}/mastery")->assertOk()->json('data.mastery');
        $this->assertNotNull($mastery['score']);
        $this->assertSame('mastery-v1', $mastery['algorithm_version']);
        $this->assertSame(3, $mastery['evidence']['total_events']);
        $this->assertNotEmpty($mastery['history']);

        $parentMastery = $this->getJson("/api/topics/{$parent->id}/mastery")->assertOk()->json('data.mastery');
        $this->assertTrue($parentMastery['is_rollup']);
        $this->assertSame($mastery['score'], $parentMastery['score']);

        // Prior historical snapshot from yesterday must be preserved untouched when new reviews happen today
        TopicMasterySnapshot::create([
            'user_id' => $user->id,
            'subject_topic_id' => $topic->id,
            'captured_date' => CarbonImmutable::today()->subDays(3)->toDateString(),
            'algorithm_version' => 'mastery-v1',
            'score' => 52,
            'status' => 'developing',
            'evidence_count' => 3,
        ]);

        $recheck = $this->getJson("/api/topics/{$topic->id}/mastery")->assertOk()->json('data.mastery');
        $this->assertSame(52, $recheck['previous_score']);
        $this->assertSame($recheck['score'] - 52, $recheck['score_delta']);

        // Deleting a topic with recorded learning history must be blocked (422) -> archive instead
        $this->deleteJson("/api/topics/{$topic->id}")->assertUnprocessable();
        $this->postJson("/api/topics/{$topic->id}/archive")->assertOk();
        $this->assertSame(3, LearningEvidenceEvent::where('subject_topic_id', $topic->id)->count());

        // Cross-user isolation on mastery endpoint
        Sanctum::actingAs($other);
        $this->getJson("/api/topics/{$topic->id}/mastery")->assertNotFound();
    }

    public function test_linking_existing_reviewed_card_to_new_topic_backfills_evidence_idempotently(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $subject = Subject::create([
            'user_id' => $user->id,
            'name' => 'Databases',
            'code' => 'IT302',
            'difficulty_level' => 'Moderate',
            'color' => '#226853',
            'semester' => '1st Semester 2026',
        ]);

        $deck = FlashcardDeck::create(['user_id' => $user->id, 'subject_id' => $subject->id, 'name' => 'SQL']);
        $c1 = Flashcard::create(['user_id' => $user->id, 'deck_id' => $deck->id, 'front' => 'Q1', 'back' => 'A1']);
        $c2 = Flashcard::create(['user_id' => $user->id, 'deck_id' => $deck->id, 'front' => 'Q2', 'back' => 'A2']);
        $c3 = Flashcard::create(['user_id' => $user->id, 'deck_id' => $deck->id, 'front' => 'Q3', 'back' => 'A3']);

        $sessionId = $this->postJson('/api/reviews/sessions', ['mode' => 'scheduled', 'deck_id' => $deck->id])
            ->assertCreated()->json('session.id');

        foreach ([$c1, $c2, $c3] as $i => $c) {
            $this->postJson("/api/reviews/sessions/{$sessionId}/submit", [
                'flashcard_id' => $c->id,
                'rating' => 'good',
                'idempotency_key' => "backfill-{$i}",
            ])->assertOk();
        }

        // Now create topic AFTER reviews already exist and link the deck
        $topicId = $this->postJson("/api/subjects/{$subject->id}/topics", [
            'name' => 'Normalization',
            'deck_ids' => [$deck->id],
        ])->assertCreated()->json('data.id');

        // Re-syncing links a second time must remain idempotent (still 3 events, not 6)
        $this->putJson("/api/topics/{$topicId}/links", ['deck_ids' => [$deck->id]])->assertOk();

        $this->assertSame(3, LearningEvidenceEvent::where('subject_topic_id', $topicId)->count());
        $mastery = $this->getJson("/api/topics/{$topicId}/mastery")->assertOk()->json('data.mastery');
        $this->assertNotNull($mastery['score']);
    }

    public function test_learning_intelligence_workspace_and_dashboard_integration_on_demo_workspace(): void
    {
        $res = $this->postJson('/api/demo/start')->assertCreated();
        $token = $res->json('token');

        $intel = $this->withToken($token)->getJson('/api/learning-intelligence')->assertOk()->json('data');
        $this->assertSame('mastery-v1', $intel['algorithm_version']);
        $this->assertGreaterThanOrEqual(4, $intel['overview']['total_topics']);
        $this->assertGreaterThanOrEqual(2, $intel['overview']['measured_topics']);
        $this->assertNotEmpty($intel['gaps']);
        $this->assertNotEmpty($intel['confidence_divergences']);
        $this->assertNotEmpty($intel['mastery_trend']);
        $this->assertNotEmpty($intel['recent_evidence']);

        // Dashboard and Subjects list surface consistent compact learning intelligence summaries
        $dash = $this->withToken($token)->getJson('/api/dashboard')->assertOk()->json();
        $this->assertArrayHasKey('learning_intelligence', $dash);
        $this->assertGreaterThanOrEqual(2, $dash['learning_intelligence']['measured_topics']);

        $subjects = $this->withToken($token)->getJson('/api/subjects')->assertOk()->json('data');
        $this->assertArrayHasKey('topics_summary', $subjects[0]);
    }
}
