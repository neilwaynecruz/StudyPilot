<?php

namespace Tests\Feature;

use App\Models\StudyBlock;
use App\Models\StudySession;
use App\Models\Subject;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RecoveryDetectionPhase12BTest extends TestCase
{
    use RefreshDatabase;

    private function makeSubject(User $user, string $code = 'IT 304'): Subject
    {
        return Subject::create([
            'user_id' => $user->id,
            'name' => 'Computer Networking',
            'code' => $code,
            'difficulty_level' => 'Hard',
            'color' => '#226853',
            'semester' => '1st Semester 2026',
        ]);
    }

    public function test_detects_missed_partial_grace_and_completed_outside_blocks_accurately(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-24 20:00:00', 'Asia/Manila'));
        try {
            $user = User::factory()->create();
            $other = User::factory()->create();
            Sanctum::actingAs($user);

            foreach ([1, 2, 3, 4, 5, 6, 7] as $dow) {
                $user->studyAvailabilities()->create([
                    'day_of_week' => $dow,
                    'start_time' => '18:00:00',
                    'end_time' => '21:00:00',
                ]);
            }

            $subject = $this->makeSubject($user);

            $unfinishedTask = Task::create([
                'user_id' => $user->id,
                'subject_id' => $subject->id,
                'title' => 'VLSM Lab',
                'task_type' => 'Assignment',
                'priority' => 'High',
                'difficulty' => 'Hard',
                'due_date' => '2026-12-27',
                'estimated_hours' => 2.0,
                'progress' => 25,
                'status' => 'In Progress',
            ]);
            // 2 of 4 subtasks done (50%) -> effective progress floor becomes 50% (60m remaining, not 90m)
            $unfinishedTask->subtasks()->createMany([
                ['title' => 'Part A', 'is_completed' => true],
                ['title' => 'Part B', 'is_completed' => true],
                ['title' => 'Part C', 'is_completed' => false],
                ['title' => 'Part D', 'is_completed' => false],
            ]);

            $completedTask = Task::create([
                'user_id' => $user->id,
                'subject_id' => $subject->id,
                'title' => 'Finished Reading',
                'task_type' => 'Assignment',
                'priority' => 'Low',
                'difficulty' => 'Easy',
                'due_date' => '2026-12-26',
                'estimated_hours' => 1.0,
                'progress' => 100,
                'status' => 'Completed',
            ]);

            // 1. Elapsed > 15m ago, 0 sessions -> actionable_missed
            $missed = StudyBlock::create([
                'user_id' => $user->id,
                'subject_id' => $subject->id,
                'task_id' => $unfinishedTask->id,
                'scheduled_start' => '2026-12-23 19:00:00',
                'scheduled_end' => '2026-12-23 20:00:00',
                'planned_minutes' => 60,
                'block_type' => 'task',
                'status' => 'scheduled',
            ]);

            // 2. Elapsed > 15m ago, 25m of 60m logged -> partially_completed (shortfall 35m)
            $partial = StudyBlock::create([
                'user_id' => $user->id,
                'subject_id' => $subject->id,
                'task_id' => $unfinishedTask->id,
                'scheduled_start' => '2026-12-24 17:00:00',
                'scheduled_end' => '2026-12-24 18:00:00',
                'planned_minutes' => 60,
                'block_type' => 'task',
                'status' => 'scheduled',
            ]);
            StudySession::create([
                'user_id' => $user->id,
                'subject_id' => $subject->id,
                'task_id' => $unfinishedTask->id,
                'study_block_id' => $partial->id,
                'duration_minutes' => 25,
                'session_date' => '2026-12-24',
            ]);

            // 3. Elapsed ONLY 10m ago (within 15m grace window) -> in_progress, NOT missed!
            StudyBlock::create([
                'user_id' => $user->id,
                'subject_id' => $subject->id,
                'task_id' => $unfinishedTask->id,
                'scheduled_start' => '2026-12-24 19:00:00',
                'scheduled_end' => '2026-12-24 19:50:00',
                'planned_minutes' => 50,
                'block_type' => 'task',
                'status' => 'scheduled',
            ]);

            // 4. Elapsed > 15m ago, but linked task is already Completed -> completed_outside_block, NOT missed!
            StudyBlock::create([
                'user_id' => $user->id,
                'subject_id' => $subject->id,
                'task_id' => $completedTask->id,
                'scheduled_start' => '2026-12-22 19:00:00',
                'scheduled_end' => '2026-12-22 20:00:00',
                'planned_minutes' => 60,
                'block_type' => 'task',
                'status' => 'scheduled',
            ]);

            $res = $this->getJson('/api/recovery/assessment?days=7')->assertOk()->json('data');

            $this->assertSame(1, $res['summary']['actionable_missed_count']);
            $this->assertSame(1, $res['summary']['partially_completed_count']);
            $this->assertSame(1, $res['summary']['completed_outside_block_count']);
            $this->assertCount(1, $res['in_progress_blocks']);
            $this->assertSame('recovery_recommended', $res['status']);
            // True remaining workload respects subtask 50% floor (60m), NOT 120m of missed blocks double-counted!
            $this->assertSame(60, $res['summary']['true_remaining_workload_minutes']);

            // Cross-user isolation: another user cannot resolve Alice's block
            Sanctum::actingAs($other);
            $this->postJson("/api/recovery/blocks/{$missed->id}/resolve", ['action' => 'cancelled'])->assertNotFound();
            $bobAssessment = $this->getJson('/api/recovery/assessment')->assertOk()->json('data');
            $this->assertSame('on_track', $bobAssessment['status']);
            $this->assertSame(0, $bobAssessment['summary']['total_needing_attention']);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_reports_no_available_time_and_deadline_at_risk_honestly(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-24 10:00:00', 'Asia/Manila'));
        try {
            $user = User::factory()->create();
            Sanctum::actingAs($user);
            $subject = $this->makeSubject($user, 'IT 301');

            Task::create([
                'user_id' => $user->id,
                'subject_id' => $subject->id,
                'title' => 'Database Schema',
                'task_type' => 'Project',
                'priority' => 'High',
                'difficulty' => 'Hard',
                'due_date' => '2026-12-25',
                'estimated_hours' => 5.0,
                'progress' => 0,
                'status' => 'Pending',
            ]);

            // Zero availability -> no_available_time
            $noCap = $this->getJson('/api/recovery/assessment')->assertOk()->json('data');
            $this->assertSame('no_available_time', $noCap['status']);
            $this->assertSame(0, $noCap['summary']['usable_capacity_minutes']);

            // Add 1 hour/day availability (< 5h needed before Dec 25) -> deadline_at_risk
            foreach ([4, 5] as $dow) {
                $user->studyAvailabilities()->create([
                    'day_of_week' => $dow,
                    'start_time' => '19:00:00',
                    'end_time' => '20:00:00',
                ]);
            }

            $atRisk = $this->getJson('/api/recovery/assessment')->assertOk()->json('data');
            $this->assertSame('deadline_at_risk', $atRisk['status']);
            $this->assertSame('deadline_first', $atRisk['recommended_strategy']);
            $this->assertGreaterThan(0, $atRisk['summary']['deadline_shortfalls_count']);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
