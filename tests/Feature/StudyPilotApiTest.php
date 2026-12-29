<?php

namespace Tests\Feature;

use App\Models\Reviewer;
use App\Models\Subject;
use App\Models\Task;
use App\Models\TaskSubtask;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudyPilotApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_register_login_access_dashboard_and_logout(): void
    {
        $register = $this->postJson('/api/register', [
            'name' => 'Alex Rivera',
            'email' => 'alex@studypilot.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'program' => 'BS Computer Science',
            'semester' => '1st Semester 2026-2027',
        ]);

        $register->assertCreated()->assertJsonStructure(['user', 'token']);

        // Duplicate email rejected
        $this->postJson('/api/register', [
            'name' => 'Alex Two',
            'email' => 'alex@studypilot.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertUnprocessable();

        $token = $register->json('token');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonStructure([
                'overview',
                'academic_risk',
                'today_priorities',
                'upcoming_deadlines',
                'subject_health',
                'charts',
            ]);

        // Empty-user analytics handles zero denominators cleanly
        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/analytics')
            ->assertOk()
            ->assertJsonPath('summary.completion_rate', 0);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/logout')
            ->assertOk();
    }

    public function test_password_change_revokes_other_tokens_and_invalid_login_fails(): void
    {
        $user = User::factory()->create(['password' => bcrypt('oldpassword1')]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'wrongpassword',
        ])->assertUnprocessable();

        $tokenA = $user->createToken('device-a')->plainTextToken;
        $tokenB = $user->createToken('device-b')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$tokenA}")
            ->putJson('/api/password', [
                'current_password' => 'oldpassword1',
                'password' => 'newpassword1',
                'password_confirmation' => 'newpassword1',
            ])
            ->assertOk();

        // Only device-a token should remain
        $this->assertSame(1, $user->tokens()->count());
        $this->assertNotEmpty($tokenB);
    }

    public function test_users_cannot_access_or_link_other_users_resources(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $aliceSubject = Subject::create([
            'user_id' => $alice->id,
            'name' => 'Private Course',
            'code' => 'CS 999',
            'difficulty_level' => 'Hard',
            'color' => '#0F6E5C',
            'semester' => '1st Semester 2026-2027',
        ]);
        $bobSubject = Subject::create([
            'user_id' => $bob->id,
            'name' => 'Bob Course',
            'code' => 'CS 101',
            'difficulty_level' => 'Easy',
            'color' => '#1D4ED8',
            'semester' => '1st Semester 2026-2027',
        ]);

        $aliceTask = Task::create([
            'user_id' => $alice->id,
            'subject_id' => $aliceSubject->id,
            'title' => 'Alice Secret Task',
            'task_type' => 'Assignment',
            'priority' => 'High',
            'difficulty' => 'Hard',
            'due_date' => CarbonImmutable::tomorrow()->toDateString(),
            'progress' => 20,
            'status' => 'In Progress',
        ]);
        $aliceSubtask = TaskSubtask::create([
            'task_id' => $aliceTask->id,
            'title' => 'Private Step',
            'is_completed' => false,
        ]);
        $aliceReviewer = Reviewer::create([
            'user_id' => $alice->id,
            'subject_id' => $aliceSubject->id,
            'title' => 'Alice Notes',
            'topic' => 'Secret Topic',
            'confidence_level' => 'little',
        ]);

        Storage::fake('local')->put('reviewers/alice.txt', 'Private notes');
        $aliceReviewer->forceFill(['attachment_path' => 'reviewers/alice.txt', 'attachment_name' => 'alice.txt'])->save();
        $attachment = "/api/reviewers/{$aliceReviewer->id}/attachment";
        $this->actingAs($alice, 'sanctum')->getJson($attachment)->assertDownload('alice.txt');
        $this->actingAs($bob, 'sanctum')->getJson($attachment)->assertNotFound();
        $bobTask = $aliceTask->replicate();
        $bobTask->forceFill(['user_id' => $bob->id, 'subject_id' => $bobSubject->id])->save();
        $this->deleteJson("/api/tasks/{$bobTask->id}/subtasks/{$aliceSubtask->id}")->assertNotFound();
        $this->assertModelExists($aliceSubtask);

        // Direct IDOR checks
        $this->actingAs($bob, 'sanctum')->getJson("/api/subjects/{$aliceSubject->id}")->assertNotFound();
        $this->actingAs($bob, 'sanctum')->getJson("/api/tasks/{$aliceTask->id}")->assertNotFound();
        $this->actingAs($bob, 'sanctum')->deleteJson("/api/tasks/{$aliceTask->id}")->assertNotFound();
        $this->actingAs($bob, 'sanctum')->deleteJson("/api/reviewers/{$aliceReviewer->id}")->assertNotFound();
        $this->actingAs($bob, 'sanctum')
            ->patchJson("/api/tasks/{$aliceTask->id}/subtasks/{$aliceSubtask->id}", ['is_completed' => true])
            ->assertNotFound();

        // Cross-user foreign-key linking prevention
        $this->actingAs($bob, 'sanctum')
            ->postJson('/api/tasks', [
                'subject_id' => $aliceSubject->id,
                'title' => 'Hijack Task',
                'task_type' => 'Assignment',
                'priority' => 'Low',
                'difficulty' => 'Easy',
                'due_date' => CarbonImmutable::tomorrow()->toDateString(),
            ])
            ->assertUnprocessable();

        $this->actingAs($bob, 'sanctum')
            ->postJson('/api/study-sessions', [
                'subject_id' => $bobSubject->id,
                'task_id' => $aliceTask->id,
                'duration_minutes' => 30,
                'session_date' => CarbonImmutable::today()->toDateString(),
            ])
            ->assertUnprocessable();
    }

    public function test_study_session_rejects_mismatched_subject_task_and_future_date(): void
    {
        $user = User::factory()->create();
        $dbSubject = Subject::create([
            'user_id' => $user->id, 'name' => 'Database', 'code' => 'IT 301',
            'difficulty_level' => 'Hard', 'color' => '#0F6E5C', 'semester' => '1st Semester 2026-2027',
        ]);
        $netSubject = Subject::create([
            'user_id' => $user->id, 'name' => 'Networking', 'code' => 'IT 304',
            'difficulty_level' => 'Hard', 'color' => '#B91C1C', 'semester' => '1st Semester 2026-2027',
        ]);
        $dbTask = Task::create([
            'user_id' => $user->id, 'subject_id' => $dbSubject->id, 'title' => 'ERD Task',
            'task_type' => 'Project', 'priority' => 'High', 'difficulty' => 'Hard',
            'due_date' => CarbonImmutable::tomorrow()->toDateString(), 'progress' => 20, 'status' => 'In Progress',
        ]);

        // Mismatched task_id (belongs to Database, session tagged Networking)
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/study-sessions', [
                'subject_id' => $netSubject->id,
                'task_id' => $dbTask->id,
                'duration_minutes' => 45,
                'session_date' => CarbonImmutable::today()->toDateString(),
            ])
            ->assertUnprocessable();

        // Future study session rejected
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/study-sessions', [
                'subject_id' => $dbSubject->id,
                'task_id' => $dbTask->id,
                'duration_minutes' => 45,
                'session_date' => CarbonImmutable::tomorrow()->toDateString(),
            ])
            ->assertUnprocessable();
    }

    public function test_task_status_consistency_rejects_manual_overdue_and_reopens_using_subtasks(): void
    {
        $user = User::factory()->create();
        $subject = Subject::create([
            'user_id' => $user->id, 'name' => 'Web Dev', 'code' => 'IT 307',
            'difficulty_level' => 'Moderate', 'color' => '#1D4ED8', 'semester' => '1st Semester 2026-2027',
        ]);

        // Cannot persist 'Overdue' directly
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/tasks', [
                'subject_id' => $subject->id,
                'title' => 'Invalid Status',
                'task_type' => 'Assignment',
                'priority' => 'Medium',
                'difficulty' => 'Easy',
                'due_date' => CarbonImmutable::tomorrow()->toDateString(),
                'status' => 'Overdue',
            ])
            ->assertUnprocessable();

        // Create task with 2 subtasks (1 done = 50% when reopened)
        $res = $this->actingAs($user, 'sanctum')
            ->postJson('/api/tasks', [
                'subject_id' => $subject->id,
                'title' => 'API Task',
                'task_type' => 'Project',
                'priority' => 'High',
                'difficulty' => 'Moderate',
                'due_date' => CarbonImmutable::tomorrow()->toDateString(),
                'status' => 'In Progress',
                'progress' => 50,
                'subtasks' => [
                    ['title' => 'Step 1', 'is_completed' => true],
                    ['title' => 'Step 2', 'is_completed' => false],
                ],
            ])
            ->assertCreated();

        $taskId = $res->json('data.id');

        // Mark complete -> 100%, completed_at populated
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/tasks/{$taskId}/toggle-complete")
            ->assertOk()
            ->assertJsonPath('data.progress', 100)
            ->assertJsonPath('data.status', 'Completed');

        // Reopen -> derives 50% from subtasks and clears completed_at
        $this->actingAs($user, 'sanctum')
            ->postJson("/api/tasks/{$taskId}/toggle-complete")
            ->assertOk()
            ->assertJsonPath('data.progress', 50)
            ->assertJsonPath('data.status', 'In Progress')
            ->assertJsonPath('data.completed_at', null);
    }

    public function test_smart_rule_based_scoring_and_weak_topics_work(): void
    {
        $user = User::factory()->create();
        $subject = Subject::create([
            'user_id' => $user->id,
            'name' => 'Database Management',
            'code' => 'IT 301',
            'difficulty_level' => 'Hard',
            'color' => '#0F6E5C',
            'semester' => '1st Semester 2026-2027',
        ]);

        $criticalTask = Task::create([
            'user_id' => $user->id,
            'subject_id' => $subject->id,
            'title' => 'Finish Database ERD',
            'task_type' => 'Project',
            'priority' => 'High',
            'difficulty' => 'Hard',
            'due_date' => CarbonImmutable::tomorrow()->toDateString(),
            'estimated_hours' => 3.0,
            'progress' => 20,
            'status' => 'In Progress',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/reviewers', [
                'subject_id' => $subject->id,
                'title' => 'Normalization Notes',
                'topic' => '3NF & BCNF',
                'content' => 'Remove transitive dependencies.',
                'tags' => ['erd', 'midterm'],
                'confidence_level' => 'not_understood',
            ])
            ->assertCreated();

        $loadResponse = $this->actingAs($user, 'sanctum')
            ->getJson('/api/study-load')
            ->assertOk();

        // Due tomorrow (+40) + High priority (+20) + Hard task (+20) + Progress <30% (+20) + Hard subject (+10) = 110
        $this->assertSame($criticalTask->id, $loadResponse->json('top_priority.task_id'));
        $this->assertSame(110, $loadResponse->json('top_priority.priority_score'));
        $this->assertSame('Critical', $loadResponse->json('top_priority.risk_label'));

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/reviewers?weak=1')
            ->assertOk()
            ->assertJsonCount(1, 'weak_topics')
            ->assertJsonPath('weak_topics.0.topic', '3NF & BCNF');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/study-plan')
            ->assertOk()
            ->assertJsonStructure(['total_minutes', 'blocks', 'neglected_subject_alert']);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/academic-risk')
            ->assertOk()
            ->assertJsonStructure(['level', 'score', 'explanation', 'recommendation', 'factors']);
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/dashboard')->assertUnauthorized();
        $this->getJson('/api/subjects')->assertUnauthorized();
        $this->getJson('/api/tasks')->assertUnauthorized();
        $this->getJson('/api/analytics')->assertUnauthorized();
    }
}
