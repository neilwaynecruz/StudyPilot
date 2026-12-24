<?php

namespace Tests\Feature;

use App\Models\RecoveryPlan;
use App\Models\StudyBlock;
use App\Models\Subject;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RecoveryApprovalPhase12DTest extends TestCase
{
    use RefreshDatabase;

    public function test_accept_idempotency_stale_conflict_locked_preservation_and_outcomes(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-24 09:00:00', 'Asia/Manila'));
        try {
            $alice = User::factory()->create();
            $bob = User::factory()->create();
            Sanctum::actingAs($alice);

            foreach ([1, 2, 3, 4, 5, 6, 7] as $dow) {
                $alice->studyAvailabilities()->create([
                    'day_of_week' => $dow,
                    'start_time' => '18:00:00',
                    'end_time' => '21:00:00',
                ]);
            }

            $sub = Subject::create(['user_id' => $alice->id, 'name' => 'Networking', 'code' => 'IT 304', 'difficulty_level' => 'Hard', 'color' => '#226853', 'semester' => '1st Sem']);
            $task = Task::create([
                'user_id' => $alice->id, 'subject_id' => $sub->id, 'title' => 'VLSM Lab',
                'task_type' => 'Assignment', 'priority' => 'High', 'difficulty' => 'Hard',
                'due_date' => '2026-12-27', 'estimated_hours' => 2.0, 'progress' => 0, 'status' => 'In Progress',
            ]);

            $missed = StudyBlock::create([
                'user_id' => $alice->id, 'subject_id' => $sub->id, 'task_id' => $task->id,
                'scheduled_start' => '2026-12-23 19:00:00', 'scheduled_end' => '2026-12-23 20:00:00',
                'planned_minutes' => 60, 'block_type' => 'task', 'status' => 'scheduled',
            ]);

            $locked = StudyBlock::create([
                'user_id' => $alice->id, 'subject_id' => $sub->id, 'task_id' => $task->id,
                'scheduled_start' => '2026-12-25 18:00:00', 'scheduled_end' => '2026-12-25 19:00:00',
                'planned_minutes' => 60, 'block_type' => 'manual', 'status' => 'scheduled', 'is_locked' => true,
            ]);

            $preview = $this->postJson('/api/recovery/preview', ['days' => 7, 'strategy' => 'balanced'])
                ->assertOk()
                ->json('data');

            $fp = $preview['schedule_fingerprint'];

            // 1. Stale plan conflict: mutate task progress after preview -> accept MUST return 409
            $task->update(['progress' => 20]);
            $this->postJson('/api/recovery/accept', [
                'strategy' => 'balanced',
                'days' => 7,
                'fingerprint' => $fp,
                'idempotency_key' => 'rec-key-stale',
            ])->assertStatus(409);

            // Refresh preview with updated progress
            $freshPreview = $this->postJson('/api/recovery/preview', ['days' => 7, 'strategy' => 'balanced'])
                ->assertOk()
                ->json('data');

            // 2. Rejecting records history without modifying blocks
            $this->postJson('/api/recovery/reject', [
                'strategy' => 'balanced',
                'days' => 7,
                'fingerprint' => $freshPreview['schedule_fingerprint'],
                'reason' => 'Want to compare deadline-first instead.',
            ])->assertOk();
            $this->assertSame('scheduled', $missed->fresh()->status);

            // 3. Invalid student edit overlapping locked block is rejected with 422 and rolls back cleanly
            $badEdit = $freshPreview['proposed_blocks'];
            $badEdit[0]['scheduled_start'] = '2026-12-25 18:15:00';
            $this->postJson('/api/recovery/accept', [
                'strategy' => 'balanced',
                'days' => 7,
                'fingerprint' => $freshPreview['schedule_fingerprint'],
                'idempotency_key' => 'rec-key-bad-edit',
                'edited_blocks' => $badEdit,
            ])->assertUnprocessable();
            $this->assertSame('scheduled', $missed->fresh()->status);

            // 4. Valid acceptance applies transactionally, marks missed block rescheduled, preserves locked block
            $accepted = $this->postJson('/api/recovery/accept', [
                'strategy' => 'balanced',
                'days' => 7,
                'fingerprint' => $freshPreview['schedule_fingerprint'],
                'idempotency_key' => 'rec-key-valid-1',
            ])->assertOk()->assertJsonPath('already_accepted', false)->json();

            $this->assertSame('rescheduled', $missed->fresh()->status);
            $this->assertSame('scheduled', $locked->fresh()->status);
            $this->assertTrue($locked->fresh()->is_locked);
            $this->assertNotEmpty($accepted['blocks']);
            $this->assertSame($accepted['recovery_plan_id'], $accepted['blocks'][0]['recovery_plan_id']);
            $this->assertSame($missed->id, $accepted['blocks'][0]['rescheduled_from_block_id']);

            // 5. Duplicate acceptance with same idempotency_key returns cleanly without duplicating blocks
            $blockCountBefore = StudyBlock::where('user_id', $alice->id)->count();
            $this->postJson('/api/recovery/accept', [
                'strategy' => 'balanced',
                'days' => 7,
                'fingerprint' => $freshPreview['schedule_fingerprint'],
                'idempotency_key' => 'rec-key-valid-1',
            ])->assertOk()->assertJsonPath('already_accepted', true);
            $this->assertSame($blockCountBefore, StudyBlock::where('user_id', $alice->id)->count());

            // 6. History & outcomes reflect 1 accepted, 1 rejected, and live block counts
            $history = $this->getJson('/api/recovery/history')->assertOk()->json('data');
            $this->assertSame(1, $history['outcomes']['plans_accepted']);
            $this->assertSame(1, $history['outcomes']['plans_rejected']);
            $this->assertGreaterThan(0, $history['outcomes']['recovery_blocks_pending']);

            // 7. Cross-user privacy: Bob sees zero of Alice's recovery history
            Sanctum::actingAs($bob);
            $bobHistory = $this->getJson('/api/recovery/history')->assertOk()->json('data');
            $this->assertCount(0, $bobHistory['history']);
            $this->assertSame(0, $bobHistory['outcomes']['plans_accepted']);
            $this->assertSame(2, RecoveryPlan::count());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
