<?php

namespace Tests\Feature;

use App\Models\Flashcard;
use App\Models\FlashcardDeck;
use App\Models\Reviewer;
use App\Models\StudyAvailability;
use App\Models\Subject;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LearningPhase6BTest extends TestCase
{
    use RefreshDatabase;

    private function makeSubject(User $user, string $code = 'CS 101'): Subject
    {
        return Subject::create([
            'user_id' => $user->id,
            'name' => "Subject {$code}",
            'code' => $code,
            'difficulty_level' => 'Moderate',
            'color' => '#176A58',
            'semester' => '1st Semester 2026-2027',
        ]);
    }

    public function test_deck_card_crud_subject_compatibility_and_archive_preservation(): void
    {
        $user = User::factory()->create();
        $subA = $this->makeSubject($user, 'IT 301');
        $subB = $this->makeSubject($user, 'IT 304');
        $revB = Reviewer::create([
            'user_id' => $user->id,
            'subject_id' => $subB->id,
            'title' => 'OSI',
            'topic' => 'OSI Layers',
            'content' => 'Notes',
            'confidence_level' => 'little',
        ]);

        Sanctum::actingAs($user);

        $deckRes = $this->postJson('/api/flashcard-decks', [
            'subject_id' => $subA->id,
            'name' => 'SQL Basics',
        ])->assertCreated();
        $deckId = $deckRes->json('data.id');

        // Reject cross-subject reviewer linkage
        $this->postJson('/api/flashcards', [
            'deck_id' => $deckId,
            'reviewer_id' => $revB->id,
            'front' => 'Q?',
            'back' => 'A.',
        ])->assertStatus(422);

        $cardRes = $this->postJson('/api/flashcards', [
            'deck_id' => $deckId,
            'front' => 'What is 3NF?',
            'back' => 'No transitive dependencies.',
            'topic' => 'Normalization',
        ])->assertCreated();
        $cardId = $cardRes->json('data.id');

        // Archive deck excludes it from active queue while preserving card
        $this->postJson("/api/flashcard-decks/{$deckId}/archive")->assertOk();
        $this->assertSame(0, $this->getJson('/api/reviews/queue')->json('counts.total_eligible'));
        $this->assertDatabaseHas('flashcards', ['id' => $cardId, 'deck_id' => $deckId]);

        // Restore re-exposes card
        $this->postJson("/api/flashcard-decks/{$deckId}/restore")->assertOk();
        $this->assertSame(1, $this->getJson('/api/reviews/queue')->json('counts.total_eligible'));
    }

    public function test_idempotency_stale_version_conflict_and_free_practice_isolation(): void
    {
        $user = User::factory()->create();
        $sub = $this->makeSubject($user);
        $deck = FlashcardDeck::create(['user_id' => $user->id, 'subject_id' => $sub->id, 'name' => 'Deck 1']);
        $card = Flashcard::create([
            'user_id' => $user->id,
            'deck_id' => $deck->id,
            'front' => 'Front',
            'back' => 'Back',
            'state' => 'review',
            'interval_days' => 3,
            'due_at' => CarbonImmutable::today()->subDay(),
            'version' => 1,
        ]);

        Sanctum::actingAs($user);

        // Free practice logs event without changing schedule or version
        $freeSess = $this->postJson('/api/reviews/sessions', ['mode' => 'free', 'deck_id' => $deck->id])->assertCreated()->json('session.id');
        $this->postJson("/api/reviews/sessions/{$freeSess}/submit", [
            'flashcard_id' => $card->id,
            'rating' => 'again',
            'idempotency_key' => 'free-1',
        ])->assertOk()->assertJsonPath('review.is_scheduled', false);

        $card->refresh();
        $this->assertSame('review', $card->state);
        $this->assertSame(3, $card->interval_days);
        $this->assertSame(1, $card->version);

        // Scheduled review advances state once; repeating same idempotency_key does not double-advance
        $schedSess = $this->postJson('/api/reviews/sessions', ['mode' => 'scheduled', 'deck_id' => $deck->id])->assertCreated()->json('session.id');
        $this->postJson("/api/reviews/sessions/{$schedSess}/submit", [
            'flashcard_id' => $card->id,
            'rating' => 'good',
            'idempotency_key' => 'sched-1',
            'expected_version' => 1,
        ])->assertOk()->assertJsonPath('card.interval_days', 7)->assertJsonPath('duplicate', false);

        $this->postJson("/api/reviews/sessions/{$schedSess}/submit", [
            'flashcard_id' => $card->id,
            'rating' => 'good',
            'idempotency_key' => 'sched-1',
            'expected_version' => 1,
        ])->assertOk()->assertJsonPath('duplicate', true)->assertJsonPath('card.interval_days', 7);

        // Stale expected_version returns 409 Conflict
        $this->postJson("/api/reviews/sessions/{$schedSess}/submit", [
            'flashcard_id' => $card->id,
            'rating' => 'easy',
            'idempotency_key' => 'sched-stale',
            'expected_version' => 1,
        ])->assertStatus(409);

        // Analytics separates scheduled (1) from free practice (1) and flags < 3 as Insufficient data
        $analytics = $this->getJson('/api/reviews/analytics')->assertOk()->json();
        $this->assertSame(1, $analytics['scheduled_reviews_30d']);
        $this->assertSame(1, $analytics['free_practice_reviews_30d']);
        $this->assertNull($analytics['recall_success_rate']);
    }

    public function test_finishing_reviews_twice_records_only_one_study_session_and_uses_saved_ratings(): void
    {
        $user = User::factory()->create();
        $subject = $this->makeSubject($user);
        $deck = $user->flashcardDecks()->create(['subject_id' => $subject->id, 'name' => 'Study deck']);
        $start = CarbonImmutable::now();
        $block = $user->studyBlocks()->create([
            'subject_id' => $subject->id,
            'scheduled_start' => $start,
            'scheduled_end' => $start->addMinutes(15),
            'planned_minutes' => 15,
            'block_type' => 'review',
            'status' => 'scheduled',
        ]);
        Sanctum::actingAs($user);
        $input = ['mode' => 'free', 'deck_id' => $deck->id, 'study_block_id' => $block->id];

        $empty = $this->postJson('/api/reviews/sessions', $input)->assertCreated()->json('session.id');
        $this->postJson("/api/reviews/sessions/{$empty}/complete", ['duration_seconds' => 120])
            ->assertOk()->assertJsonPath('data.study_session_id', null);
        $this->assertSame('scheduled', $block->refresh()->status);

        $card = $user->flashcards()->create(['deck_id' => $deck->id, 'front' => 'Question', 'back' => 'Answer']);
        $session = $this->postJson('/api/reviews/sessions', $input)->assertCreated()->json('session.id');
        $rating = ['flashcard_id' => $card->id, 'rating' => 'good', 'idempotency_key' => 'practice-rating'];
        $this->postJson("/api/reviews/sessions/{$session}/submit", $rating)->assertOk();

        $completed = $this->postJson("/api/reviews/sessions/{$session}/complete", ['duration_seconds' => 120])
            ->assertOk()->assertJsonPath('data.cards_reviewed', 1)
            ->assertJsonPath('data.rating_breakdown', ['again' => 0, 'hard' => 0, 'good' => 1, 'easy' => 0]);
        $studySessionId = $completed->json('data.study_session_id');
        $this->assertNotNull($studySessionId);
        $this->postJson("/api/reviews/sessions/{$session}/complete", ['duration_seconds' => 240])
            ->assertOk()->assertJsonPath('data.study_session_id', $studySessionId)
            ->assertJsonPath('data.duration_seconds', 120);
        $this->postJson("/api/reviews/sessions/{$session}/submit", $rating)->assertUnprocessable();
        $this->assertSame('completed', $block->refresh()->status);
        $this->assertSame(1, $user->studySessions()->count());
        $this->assertSame(2, (int) $user->studySessions()->findOrFail($studySessionId)->duration_minutes);
    }

    public function test_review_queue_prioritizes_due_cards_and_reports_the_same_count_in_weekly_review(): void
    {
        $user = User::factory()->create();
        $subject = $this->makeSubject($user);
        $deck = $user->flashcardDecks()->create(['subject_id' => $subject->id, 'name' => 'Study deck']);
        $now = CarbonImmutable::now();
        $cards = [];
        foreach ([
            'new' => ['new', null],
            'later' => ['review', $now->addDays(2)],
            'overdue' => ['review', $now->subDay()],
            'learning' => ['learning', $now->subHours(2)],
            'relearning' => ['relearning', $now->subHour()],
            'oldest' => ['review', $now->subDays(3)],
        ] as $name => [$state, $dueAt]) {
            $cards[$name] = $user->flashcards()->create([
                'deck_id' => $deck->id, 'front' => $name, 'back' => 'Answer', 'state' => $state, 'due_at' => $dueAt,
            ])->id;
        }
        Sanctum::actingAs($user);
        $queue = $this->getJson('/api/reviews/queue')->assertOk()->assertJsonPath('counts.included_today', 5);
        $this->assertSame(
            [$cards['relearning'], $cards['learning'], $cards['oldest'], $cards['overdue'], $cards['new']],
            array_column($queue->json('cards'), 'id'),
        );
        $this->getJson('/api/weekly-review')->assertOk()->assertJsonPath('outlook.current_due_flashcards', 5);
    }

    public function test_exam_prep_indicators_and_planner_review_block_integration(): void
    {
        $user = User::factory()->create();
        $sub = $this->makeSubject($user, 'IT 310');
        $examTask = Task::create([
            'user_id' => $user->id,
            'subject_id' => $sub->id,
            'title' => 'Security Midterm Exam',
            'task_type' => 'Exam',
            'priority' => 'High',
            'difficulty' => 'Hard',
            'due_date' => CarbonImmutable::today()->addDays(4)->toDateString(),
            'estimated_hours' => 1.0,
            'progress' => 0,
            'status' => 'Pending',
        ]);

        $deck = FlashcardDeck::create(['user_id' => $user->id, 'subject_id' => $sub->id, 'name' => 'Crypto Deck']);
        Flashcard::create([
            'user_id' => $user->id,
            'deck_id' => $deck->id,
            'front' => 'CIA?',
            'back' => 'Confidentiality, Integrity, Availability',
            'state' => 'review',
            'interval_days' => 1,
            'due_at' => CarbonImmutable::today()->subDay(),
            'last_reviewed_at' => CarbonImmutable::now()->subDays(2),
        ]);

        // Plenty of availability so both exam task + independent review block fit
        for ($d = 1; $d <= 7; $d++) {
            StudyAvailability::create(['user_id' => $user->id, 'day_of_week' => $d, 'start_time' => '18:00:00', 'end_time' => '21:00:00']);
        }

        Sanctum::actingAs($user);

        $prep = $this->postJson("/api/exam-preparations/for-task/{$examTask->id}")->assertOk()->json('data');
        $prepId = $prep['id'];

        $topicRes = $this->postJson("/api/exam-preparations/{$prepId}/topics", [
            'title' => 'CIA Triad',
            'deck_id' => $deck->id,
        ])->assertCreated()->json('data');

        $topicId = $topicRes['topics'][0]['id'];
        $updated = $this->putJson("/api/exam-preparations/{$prepId}/topics/{$topicId}", [
            'is_reviewed' => true,
        ])->assertOk()->json('data');

        $this->assertSame(100, $updated['indicators']['coverage_reviewed_percent']);
        $this->assertSame(100, $updated['indicators']['flashcard_coverage_percent']);
        $this->assertSame(1, $updated['indicators']['due_backlog']);

        // Adaptive planner includes an independent 'review' block without displacing exam task
        $preview = $this->postJson('/api/planner/preview', ['days' => 7])->assertOk()->json();
        $types = collect($preview['proposed_blocks'])->pluck('block_type')->all();
        $this->assertContains('task', $types);
        $this->assertContains('review', $types);
    }

    public function test_cross_user_flashcard_and_exam_isolation(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $sub = $this->makeSubject($owner);
        $deck = FlashcardDeck::create(['user_id' => $owner->id, 'subject_id' => $sub->id, 'name' => 'Private']);
        $card = Flashcard::create(['user_id' => $owner->id, 'deck_id' => $deck->id, 'front' => 'Secret', 'back' => 'Data']);
        $task = Task::create([
            'user_id' => $owner->id,
            'subject_id' => $sub->id,
            'title' => 'Owner Exam',
            'task_type' => 'Exam',
            'priority' => 'High',
            'difficulty' => 'Hard',
            'due_date' => CarbonImmutable::today()->addDays(5)->toDateString(),
            'estimated_hours' => 2,
            'progress' => 0,
            'status' => 'Pending',
        ]);

        Sanctum::actingAs($other);

        $this->getJson("/api/flashcard-decks/{$deck->id}")->assertNotFound();
        $this->putJson("/api/flashcards/{$card->id}", ['deck_id' => $deck->id, 'front' => 'Hack', 'back' => 'Hack'])->assertNotFound();
        $this->postJson("/api/exam-preparations/for-task/{$task->id}")->assertNotFound();
    }

    public function test_learning_analytics_and_dashboard_totals_stay_accurate_after_optimizations(): void
    {
        $user = User::factory()->create();
        $activeSub = $this->makeSubject($user, 'CS 201');
        $archivedSub = $this->makeSubject($user, 'OLD 100');
        $archivedSub->update(['archived_at' => CarbonImmutable::now()->subDay()]);

        $reviewer = Reviewer::create([
            'user_id' => $user->id,
            'subject_id' => $activeSub->id,
            'title' => 'Graphs Notes',
            'topic' => 'Graphs',
            'content' => 'BFS/DFS',
            'confidence_level' => 'little',
        ]);

        $activeDeck = FlashcardDeck::create(['user_id' => $user->id, 'subject_id' => $activeSub->id, 'name' => 'Algorithms']);
        $archivedDeck = FlashcardDeck::create(['user_id' => $user->id, 'subject_id' => $archivedSub->id, 'name' => 'Old Deck']);

        $now = CarbonImmutable::now();
        $cards = [
            Flashcard::create(['user_id' => $user->id, 'deck_id' => $activeDeck->id, 'reviewer_id' => $reviewer->id, 'topic' => 'Graphs', 'front' => 'Q1', 'back' => 'A1', 'state' => 'review', 'interval_days' => 3, 'due_at' => $now->subDays(2), 'version' => 1]),
            Flashcard::create(['user_id' => $user->id, 'deck_id' => $activeDeck->id, 'reviewer_id' => $reviewer->id, 'topic' => 'Graphs', 'front' => 'Q2', 'back' => 'A2', 'state' => 'review', 'interval_days' => 3, 'due_at' => $now->subDays(1), 'version' => 1]),
            Flashcard::create(['user_id' => $user->id, 'deck_id' => $activeDeck->id, 'reviewer_id' => $reviewer->id, 'topic' => 'Graphs', 'front' => 'Q3', 'back' => 'A3', 'state' => 'relearning', 'interval_days' => 0, 'due_at' => $now->subMinutes(5), 'version' => 1]),
        ];
        // Archived-subject card must be excluded from active learning analytics
        Flashcard::create(['user_id' => $user->id, 'deck_id' => $archivedDeck->id, 'front' => 'Old', 'back' => 'Old', 'state' => 'review', 'due_at' => $now->subDays(5)]);

        Sanctum::actingAs($user);

        // 3 scheduled reviews: 2 struggles (again, hard) + 1 good => 33.3% recall success
        $sessId = $this->postJson('/api/reviews/sessions', ['mode' => 'scheduled', 'deck_id' => $activeDeck->id])
            ->assertCreated()->json('session.id');

        $this->postJson("/api/reviews/sessions/{$sessId}/submit", ['flashcard_id' => $cards[0]->id, 'rating' => 'again', 'idempotency_key' => 'opt-1', 'expected_version' => 1])->assertOk();
        $this->postJson("/api/reviews/sessions/{$sessId}/submit", ['flashcard_id' => $cards[1]->id, 'rating' => 'hard', 'idempotency_key' => 'opt-2', 'expected_version' => 1])->assertOk();
        $this->postJson("/api/reviews/sessions/{$sessId}/submit", ['flashcard_id' => $cards[2]->id, 'rating' => 'good', 'idempotency_key' => 'opt-3', 'expected_version' => 1])->assertOk();

        // Complete twice — study time must be recorded once (180s => 3 min)
        $first = $this->postJson("/api/reviews/sessions/{$sessId}/complete", ['duration_seconds' => 180])->assertOk();
        $studySessionId = $first->json('data.study_session_id');
        $this->assertNotNull($studySessionId);
        $this->postJson("/api/reviews/sessions/{$sessId}/complete", ['duration_seconds' => 300])
            ->assertOk()
            ->assertJsonPath('data.study_session_id', $studySessionId)
            ->assertJsonPath('data.duration_seconds', 180);

        $analytics = $this->getJson('/api/analytics')->assertOk()->json();
        $learning = $analytics['learning'];
        $this->assertSame(3, $learning['total_active_cards']);
        $this->assertSame(3, $learning['scheduled_reviews_30d']);
        $this->assertSame(0, $learning['free_practice_reviews_30d']);
        $this->assertEquals(33.3, $learning['recall_success_rate']);
        $this->assertNotEmpty($learning['weak_recall_topics']);
        $this->assertSame('Graphs', $learning['weak_recall_topics'][0]['topic']);
        $this->assertSame('both', $learning['weak_recall_topics'][0]['source']);

        // Dashboard and Weekly Review must reflect the exact 3 study minutes once
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('overview.study_minutes_this_week', 3);
        $this->getJson('/api/weekly-review')->assertOk()
            ->assertJsonPath('study.total_minutes', 3)
            ->assertJsonPath('learning.scheduled_reviews_count', 3);
    }
}
