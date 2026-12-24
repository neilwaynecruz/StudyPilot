<?php

namespace Tests\Feature;

use App\Models\StudyAvailability;
use App\Models\StudyBlock;
use App\Models\Subject;
use App\Models\Task;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\WorkloadForecastService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanningPhase6ATest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-28 08:00:00'); // Monday morning
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_availability_rejects_overlaps_and_exceptions_adjust_windows(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/availability', ['day_of_week' => 1, 'start_time' => '19:00', 'end_time' => '21:00'])
            ->assertCreated();

        // Overlapping window rejected
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/availability', ['day_of_week' => 1, 'start_time' => '20:00', 'end_time' => '22:00'])
            ->assertUnprocessable();

        // Reversed range rejected
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/availability', ['day_of_week' => 2, 'start_time' => '21:00', 'end_time' => '19:00'])
            ->assertUnprocessable();

        // Add unavailable exception for 19:00-20:00 on Monday 2026-12-28
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/availability/exceptions', [
                'exception_date' => '2026-12-28',
                'start_time' => '19:00',
                'end_time' => '20:00',
                'exception_type' => 'unavailable',
                'description' => 'Dinner',
            ])
            ->assertCreated();

        $windows = app(AvailabilityService::class)->windowsForPeriod(
            $user,
            CarbonImmutable::parse('2026-12-28'),
            CarbonImmutable::parse('2026-12-28'),
            true,
            CarbonImmutable::now()
        );

        // Only 20:00-21:00 (1200..1260) remains
        $this->assertSame([[1200, 1260]], $windows['2026-12-28']);
    }

    public function test_forecast_handles_zero_capacity_missing_estimates_overload_and_deadline_shortfall(): void
    {
        $user = User::factory()->create();
        $subject = Subject::create([
            'user_id' => $user->id, 'name' => 'Algorithms', 'code' => 'CS 301',
            'difficulty_level' => 'Hard', 'color' => '#176A58', 'semester' => '1st Semester 2026-2027',
        ]);

        // Zero availability
        $zero = app(WorkloadForecastService::class)->forecastForPeriod($user, CarbonImmutable::today(), 7);
        $this->assertSame('No Available Capacity', $zero['classification']);
        $this->assertNull($zero['utilization_percent']);

        // Add 2h/day Mon-Fri (10h gross)
        foreach ([1, 2, 3, 4, 5] as $dow) {
            StudyAvailability::create([
                'user_id' => $user->id, 'day_of_week' => $dow,
                'start_time' => '19:00:00', 'end_time' => '21:00:00',
            ]);
        }

        // Missing estimate task (0 estimated_hours)
        $missing = Task::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'title' => 'Unestimated Task',
            'task_type' => 'Assignment', 'priority' => 'Low', 'difficulty' => 'Easy',
            'due_date' => '2026-12-30', 'estimated_hours' => 0, 'progress' => 0, 'status' => 'Pending',
        ]);

        $missingFc = app(WorkloadForecastService::class)->forecastForPeriod($user, CarbonImmutable::today(), 7);
        $this->assertSame('Insufficient Estimates', $missingFc['classification']);
        $this->assertSame($missing->id, $missingFc['missing_estimate_tasks'][0]['task_id']);

        // Task due TODAY requiring 4h (> ~86m usable capacity today) -> deadline shortfall even though weekly looks manageable!
        Task::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'title' => 'Urgent 4h Project',
            'task_type' => 'Project', 'priority' => 'High', 'difficulty' => 'Hard',
            'due_date' => '2026-12-28', 'estimated_hours' => 4, 'progress' => 0, 'status' => 'Pending',
        ]);

        $fc = app(WorkloadForecastService::class)->forecastForPeriod($user, CarbonImmutable::today(), 7);
        $this->assertSame('Manageable', $fc['classification']); // weekly < 80%
        $this->assertNotEmpty($fc['deadline_shortfalls']);
        $this->assertGreaterThan(0, $fc['deadline_shortfalls'][0]['shortfall_minutes']);

        // Huge task drives utilization ABOVE 100% (uncapped)
        Task::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'title' => 'Massive Capstone',
            'task_type' => 'Project', 'priority' => 'High', 'difficulty' => 'Hard',
            'due_date' => '2026-12-31', 'estimated_hours' => 12, 'progress' => 0, 'status' => 'Pending',
        ]);

        $over = app(WorkloadForecastService::class)->forecastForPeriod($user, CarbonImmutable::today(), 7);
        $this->assertSame('Overloaded', $over['classification']);
        $this->assertGreaterThan(100, $over['utilization_percent']);
    }

    public function test_scheduler_enforces_constraints_stale_detection_idempotency_and_locked_blocks(): void
    {
        $user = User::factory()->create();
        $subject = Subject::create([
            'user_id' => $user->id, 'name' => 'Databases', 'code' => 'IT 301',
            'difficulty_level' => 'Hard', 'color' => '#176A58', 'semester' => '1st Semester 2026-2027',
        ]);

        StudyAvailability::create([
            'user_id' => $user->id, 'day_of_week' => 1, 'start_time' => '19:00:00', 'end_time' => '21:00:00',
        ]);
        StudyAvailability::create([
            'user_id' => $user->id, 'day_of_week' => 2, 'start_time' => '19:00:00', 'end_time' => '21:00:00',
        ]);

        // Locked block on Monday 19:00-19:45 must NEVER be overwritten or overlapped
        $locked = StudyBlock::create([
            'user_id' => $user->id,
            'subject_id' => $subject->id,
            'scheduled_start' => '2026-12-28 19:00:00',
            'scheduled_end' => '2026-12-28 19:45:00',
            'planned_minutes' => 45,
            'block_type' => 'manual',
            'status' => 'scheduled',
            'is_locked' => true,
        ]);

        // Overdue task -> tagged 'recovery'
        Task::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'title' => 'Overdue Lab',
            'task_type' => 'Assignment', 'priority' => 'High', 'difficulty' => 'Hard',
            'due_date' => '2026-12-27', 'estimated_hours' => 1, 'progress' => 0, 'status' => 'Pending',
        ]);

        // Completed task -> excluded
        Task::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'title' => 'Done Task',
            'task_type' => 'Quiz', 'priority' => 'High', 'difficulty' => 'Hard',
            'due_date' => '2026-12-28', 'estimated_hours' => 3, 'progress' => 100, 'status' => 'Completed',
        ]);

        $preview = $this->actingAs($user, 'sanctum')
            ->postJson('/api/planner/preview', ['days' => 7])
            ->assertOk()
            ->json();

        $this->assertNotEmpty($preview['proposed_blocks']);
        $this->assertSame('recovery', $preview['proposed_blocks'][0]['block_type']);
        // No overlap with locked block (19:00-19:45 + 10m break = 19:55 earliest)
        $this->assertGreaterThanOrEqual('2026-12-28 19:55:00', $preview['proposed_blocks'][0]['scheduled_start']);

        // Preview did not persist any new blocks
        $this->assertSame(1, $user->studyBlocks()->count());

        // Accept with valid fingerprint
        $accept1 = $this->actingAs($user, 'sanctum')
            ->postJson('/api/planner/accept', ['days' => 7, 'fingerprint' => $preview['fingerprint']])
            ->assertOk()
            ->assertJsonPath('already_accepted', false);

        // Duplicate acceptance is idempotent
        $accept2 = $this->actingAs($user, 'sanctum')
            ->postJson('/api/planner/accept', ['days' => 7, 'fingerprint' => $preview['fingerprint']])
            ->assertOk()
            ->assertJsonPath('already_accepted', true);

        $this->assertSame($accept1->json('plan_id'), $accept2->json('plan_id'));
        $this->assertSame('scheduled', $locked->fresh()->status);

        // Mutating task makes old fingerprint stale -> 409 Conflict
        Task::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'title' => 'Brand New Task',
            'task_type' => 'Quiz', 'priority' => 'High', 'difficulty' => 'Moderate',
            'due_date' => '2026-12-29', 'estimated_hours' => 1, 'progress' => 0, 'status' => 'Pending',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/planner/accept', ['days' => 7, 'fingerprint' => str_repeat('a', 64)])
            ->assertStatus(409);
    }

    public function test_subject_archiving_preserves_history_cancels_future_blocks_and_restores(): void
    {
        $user = User::factory()->create();
        $subject = Subject::create([
            'user_id' => $user->id, 'name' => 'Old Course', 'code' => 'OLD 101',
            'difficulty_level' => 'Easy', 'color' => '#2563EB', 'semester' => '1st Semester 2026-2027',
        ]);
        $task = Task::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'title' => 'Historical Task',
            'task_type' => 'Assignment', 'priority' => 'Medium', 'difficulty' => 'Easy',
            'due_date' => '2026-12-30', 'estimated_hours' => 1, 'progress' => 0, 'status' => 'Pending',
        ]);
        $futureBlock = StudyBlock::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'task_id' => $task->id,
            'scheduled_start' => '2026-12-29 19:00:00', 'scheduled_end' => '2026-12-29 19:45:00',
            'planned_minutes' => 45, 'status' => 'scheduled',
        ]);
        $doneBlock = StudyBlock::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'task_id' => $task->id,
            'scheduled_start' => '2026-12-26 19:00:00', 'scheduled_end' => '2026-12-26 19:45:00',
            'planned_minutes' => 45, 'status' => 'completed', 'completed_at' => now(),
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/subjects/{$subject->id}/archive")
            ->assertOk()
            ->assertJsonPath('cancelled_future_blocks', 1);

        // Excluded from active list, visible in archived list, historical task preserved
        $this->actingAs($user, 'sanctum')->getJson('/api/subjects')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($user, 'sanctum')->getJson('/api/subjects?archived=1')->assertOk()->assertJsonCount(1, 'data');
        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
        $this->assertSame('cancelled', $futureBlock->fresh()->status);
        $this->assertSame('completed', $doneBlock->fresh()->status);

        // Excluded from active dashboard
        $this->actingAs($user, 'sanctum')->getJson('/api/dashboard')->assertOk()->assertJsonPath('overview.total_subjects', 0);

        // Restore brings it back
        $this->actingAs($user, 'sanctum')->postJson("/api/subjects/{$subject->id}/restore")->assertOk();
        $this->actingAs($user, 'sanctum')->getJson('/api/subjects')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_focus_session_completes_linked_block_without_completing_task_and_isolation_holds(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $subject = Subject::create([
            'user_id' => $alice->id, 'name' => 'Networking', 'code' => 'IT 304',
            'difficulty_level' => 'Hard', 'color' => '#B9382C', 'semester' => '1st Semester 2026-2027',
        ]);
        $task = Task::create([
            'user_id' => $alice->id, 'subject_id' => $subject->id, 'title' => 'Subnet Lab',
            'task_type' => 'Assignment', 'priority' => 'High', 'difficulty' => 'Hard',
            'due_date' => '2026-12-30', 'estimated_hours' => 2, 'progress' => 25, 'status' => 'In Progress',
        ]);
        $block = StudyBlock::create([
            'user_id' => $alice->id, 'subject_id' => $subject->id, 'task_id' => $task->id,
            'scheduled_start' => '2026-12-28 19:00:00', 'scheduled_end' => '2026-12-28 19:45:00',
            'planned_minutes' => 45, 'status' => 'scheduled',
        ]);

        // Bob cannot lock, delete, or archive Alice's records
        $this->actingAs($bob, 'sanctum')->postJson("/api/study-blocks/{$block->id}/lock")->assertNotFound();
        $this->actingAs($bob, 'sanctum')->deleteJson("/api/study-blocks/{$block->id}")->assertNotFound();
        $this->actingAs($bob, 'sanctum')->postJson("/api/subjects/{$subject->id}/archive")->assertNotFound();

        // Alice saves study session linked to block -> block completed, task stays In Progress!
        $this->actingAs($alice, 'sanctum')
            ->postJson('/api/study-sessions', [
                'subject_id' => $subject->id,
                'task_id' => $task->id,
                'study_block_id' => $block->id,
                'duration_minutes' => 40,
                'session_date' => '2026-12-28',
            ])
            ->assertCreated();

        $this->assertSame('completed', $block->fresh()->status);
        $this->assertSame('In Progress', $task->fresh()->status);
        $this->assertSame(25, $task->fresh()->progress);

        // Analytics tracks planned (45) and actual (40) separately
        $analytics = $this->actingAs($alice, 'sanctum')->getJson('/api/analytics')->assertOk()->json('planning');
        $this->assertSame(45, $analytics['planned_minutes']);
        $this->assertSame(40, $analytics['actual_minutes']);
        $this->assertSame(100, $analytics['block_completion_rate']);
    }
}
