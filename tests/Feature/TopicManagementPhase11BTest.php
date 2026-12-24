<?php

namespace Tests\Feature;

use App\Models\Flashcard;
use App\Models\FlashcardDeck;
use App\Models\Reviewer;
use App\Models\Subject;
use App\Models\SubjectTopic;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TopicManagementPhase11BTest extends TestCase
{
    use RefreshDatabase;

    private function makeSubject(User $user, string $name = 'Networking', string $code = 'IT304'): Subject
    {
        return Subject::create([
            'user_id' => $user->id,
            'name' => $name,
            'code' => $code,
            'difficulty_level' => 'Hard',
            'color' => '#226853',
            'semester' => '1st Semester 2026',
        ]);
    }

    public function test_topic_hierarchy_crud_and_cycle_prevention(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $subject = $this->makeSubject($user);

        $root = $this->postJson("/api/subjects/{$subject->id}/topics", [
            'name' => 'Networking Fundamentals',
            'description' => 'Core models and addressing',
        ])->assertCreated()->json('data');

        $child = $this->postJson("/api/subjects/{$subject->id}/topics", [
            'name' => 'Subnetting',
            'parent_id' => $root['id'],
        ])->assertCreated()->json('data');

        $grandchild = $this->postJson("/api/subjects/{$subject->id}/topics", [
            'name' => 'VLSM',
            'parent_id' => $child['id'],
        ])->assertCreated()->json('data');

        // Self-parent and descendant-parent cycles must fail with 422
        $this->putJson("/api/topics/{$root['id']}", [
            'parent_id' => $root['id'],
        ])->assertUnprocessable();

        $this->putJson("/api/topics/{$root['id']}", [
            'parent_id' => $grandchild['id'],
        ])->assertUnprocessable();

        // Tree endpoint returns nested hierarchy
        $tree = $this->getJson("/api/subjects/{$subject->id}/topics")
            ->assertOk()
            ->json('tree');

        $this->assertCount(1, $tree);
        $this->assertSame('Networking Fundamentals', $tree[0]['name']);
        $this->assertSame('Subnetting', $tree[0]['children'][0]['name']);
        $this->assertSame('VLSM', $tree[0]['children'][0]['children'][0]['name']);

        // Search preserves matching descendants with their ancestor chain
        $filtered = $this->getJson("/api/subjects/{$subject->id}/topics?search=VLSM")
            ->assertOk()
            ->json('tree');
        $this->assertCount(1, $filtered);
        $this->assertSame('VLSM', $filtered[0]['children'][0]['children'][0]['name']);
    }

    public function test_archive_restore_and_cross_user_isolation(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $subjectA = $this->makeSubject($alice, 'Networking', 'IT304');
        $subjectB = $this->makeSubject($alice, 'Database Systems', 'IT302');
        $bobSubject = $this->makeSubject($bob, 'Operating Systems', 'CS301');

        Sanctum::actingAs($alice);

        $parent = $this->postJson("/api/subjects/{$subjectA->id}/topics", ['name' => 'Routing'])->assertCreated()->json('data');
        $child = $this->postJson("/api/subjects/{$subjectA->id}/topics", ['name' => 'OSPF', 'parent_id' => $parent['id']])->assertCreated()->json('data');

        // Cross-subject parent rejected
        $this->postJson("/api/subjects/{$subjectB->id}/topics", [
            'name' => 'Invalid Child',
            'parent_id' => $parent['id'],
        ])->assertUnprocessable();

        // Archive parent cascades safely to active child
        $this->postJson("/api/topics/{$parent['id']}/archive")
            ->assertOk()
            ->assertJsonPath('archived_descendants', 1);

        $activeTree = $this->getJson("/api/subjects/{$subjectA->id}/topics")->assertOk()->json('tree');
        $this->assertCount(0, $activeTree);

        // Restoring child restores archived ancestor chain so tree stays valid
        $this->postJson("/api/topics/{$child['id']}/restore")
            ->assertOk()
            ->assertJsonPath('restored_ancestors', 1);

        $this->assertFalse(SubjectTopic::find($parent['id'])->isArchived());
        $this->assertFalse(SubjectTopic::find($child['id'])->isArchived());

        // Bob cannot view, edit, archive, or create under Alice's subject/topics
        Sanctum::actingAs($bob);
        $this->getJson("/api/subjects/{$subjectA->id}/topics")->assertNotFound();
        $this->getJson("/api/topics/{$parent['id']}")->assertNotFound();
        $this->putJson("/api/topics/{$parent['id']}", ['name' => 'Hacked'])->assertNotFound();
        $this->postJson("/api/topics/{$parent['id']}/archive")->assertNotFound();
        $this->postJson("/api/subjects/{$bobSubject->id}/topics", [
            'name' => 'Cross user parent',
            'parent_id' => $parent['id'],
        ])->assertUnprocessable();
    }

    public function test_resource_associations_multi_topic_and_cross_subject_rejection(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $net = $this->makeSubject($user, 'Networking', 'IT304');
        $db = $this->makeSubject($user, 'Databases', 'IT302');

        $t1 = $this->postJson("/api/subjects/{$net->id}/topics", ['name' => 'OSI Model'])->assertCreated()->json('data');
        $t2 = $this->postJson("/api/subjects/{$net->id}/topics", ['name' => 'TCP/IP'])->assertCreated()->json('data');
        $dbTopic = $this->postJson("/api/subjects/{$db->id}/topics", ['name' => 'Normalization'])->assertCreated()->json('data');

        $deck = FlashcardDeck::create([
            'user_id' => $user->id,
            'subject_id' => $net->id,
            'name' => 'Net Core',
        ]);

        $card = Flashcard::create([
            'user_id' => $user->id,
            'deck_id' => $deck->id,
            'front' => 'Which OSI layer handles routing?',
            'back' => 'Layer 3 (Network)',
        ]);

        $reviewer = Reviewer::create([
            'user_id' => $user->id,
            'subject_id' => $net->id,
            'title' => 'Midterm Notes',
            'topic' => 'OSI & TCP/IP',
            'confidence_level' => 'little',
        ]);

        // Single flashcard and reviewer can link to multiple topics in same subject without duplicating
        $this->putJson("/api/flashcards/{$card->id}", [
            'deck_id' => $deck->id,
            'front' => $card->front,
            'back' => $card->back,
            'topic_ids' => [$t1['id'], $t2['id']],
        ])->assertOk()->assertJsonCount(2, 'data.topics');

        $this->putJson("/api/reviewers/{$reviewer->id}", [
            'subject_id' => $net->id,
            'title' => $reviewer->title,
            'topic' => $reviewer->topic,
            'confidence_level' => 'little',
            'topic_ids' => [$t1['id'], $t2['id']],
        ])->assertOk()->assertJsonCount(2, 'data.topics');

        // Cross-subject linking rejected
        $this->putJson("/api/topics/{$dbTopic['id']}/links", [
            'flashcard_ids' => [$card->id],
        ])->assertUnprocessable();

        // Topic-filtered review queue returns linked card
        $queue = $this->getJson("/api/reviews/queue?topic_id={$t1['id']}")->assertOk()->json('cards');
        $this->assertCount(1, $queue);
        $this->assertSame($card->id, $queue[0]['id']);

        // Exam topic can reference structured subject topic in same subject
        $examTask = Task::create([
            'user_id' => $user->id,
            'subject_id' => $net->id,
            'title' => 'Networking Midterm',
            'task_type' => 'Exam',
            'priority' => 'High',
            'difficulty' => 'Hard',
            'due_date' => now()->addDays(5)->toDateString(),
            'status' => 'Pending',
            'progress' => 0,
        ]);

        $prep = $this->postJson("/api/exam-preparations/for-task/{$examTask->id}")->assertOk()->json('data');
        $this->postJson("/api/exam-preparations/{$prep['id']}/topics", [
            'title' => 'OSI Layers',
            'subject_topic_id' => $t1['id'],
        ])->assertCreated()->assertJsonPath('data.topics.0.subject_topic.id', $t1['id']);

        // Cross-subject topic rejected on exam topic
        $this->postJson("/api/exam-preparations/{$prep['id']}/topics", [
            'title' => 'Wrong Subject Topic',
            'subject_topic_id' => $dbTopic['id'],
        ])->assertUnprocessable();
    }
}
