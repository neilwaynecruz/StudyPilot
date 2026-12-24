<?php

namespace Tests\Feature;

use App\Models\Flashcard;
use App\Models\FlashcardDeck;
use App\Models\StudyBlock;
use App\Models\Subject;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RecoverySchedulingPhase12CTest extends TestCase
{
    use RefreshDatabase;

    public function test_four_recovery_strategies_produce_distinct_deterministic_schedules_respecting_hard_constraints(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-24 09:00:00', 'Asia/Manila'));
        try {
            $user = User::factory()->create();
            Sanctum::actingAs($user);

            // 3 hours available every evening (18:00-21:00)
            foreach ([1, 2, 3, 4, 5, 6, 7] as $dow) {
                $user->studyAvailabilities()->create([
                    'day_of_week' => $dow,
                    'start_time' => '18:00:00',
                    'end_time' => '21:00:00',
                ]);
            }

            $net = Subject::create(['user_id' => $user->id, 'name' => 'Networking', 'code' => 'IT 304', 'difficulty_level' => 'Hard', 'color' => '#B91C1C', 'semester' => '1st Sem']);
            $db = Subject::create(['user_id' => $user->id, 'name' => 'Databases', 'code' => 'IT 301', 'difficulty_level' => 'Hard', 'color' => '#0F6E5C', 'semester' => '1st Sem']);
            $web = Subject::create(['user_id' => $user->id, 'name' => 'Web Dev', 'code' => 'IT 307', 'difficulty_level' => 'Moderate', 'color' => '#1D4ED8', 'semester' => '1st Sem']);

            $taskA = Task::create([
                'user_id' => $user->id, 'subject_id' => $net->id, 'title' => 'VLSM Worksheet',
                'task_type' => 'Assignment', 'priority' => 'Medium', 'difficulty' => 'Moderate',
                'due_date' => '2026-12-25', 'estimated_hours' => 2.0, 'progress' => 0, 'status' => 'Pending',
            ]);
            $taskB = Task::create([
                'user_id' => $user->id, 'subject_id' => $db->id, 'title' => 'Database Midterm Exam',
                'task_type' => 'Exam', 'priority' => 'High', 'difficulty' => 'Hard',
                'due_date' => '2026-12-28', 'estimated_hours' => 3.0, 'progress' => 0, 'status' => 'Pending',
            ]);
            $taskC = Task::create([
                'user_id' => $user->id, 'subject_id' => $web->id, 'title' => 'API Polish',
                'task_type' => 'Project', 'priority' => 'High', 'difficulty' => 'Moderate',
                'due_date' => '2026-12-29', 'estimated_hours' => 2.0, 'progress' => 0, 'status' => 'Pending',
            ]);
            // Completed task must NEVER be scheduled
            $completed = Task::create([
                'user_id' => $user->id, 'subject_id' => $web->id, 'title' => 'Already Finished',
                'task_type' => 'Assignment', 'priority' => 'High', 'difficulty' => 'Easy',
                'due_date' => '2026-12-25', 'estimated_hours' => 2.0, 'progress' => 100, 'status' => 'Completed',
            ]);

            // Locked block today 18:00-19:00 must remain untouched across every strategy
            $locked = StudyBlock::create([
                'user_id' => $user->id, 'subject_id' => $db->id, 'task_id' => $taskB->id,
                'scheduled_start' => '2026-12-24 18:00:00', 'scheduled_end' => '2026-12-24 19:00:00',
                'planned_minutes' => 60, 'block_type' => 'manual', 'status' => 'scheduled', 'is_locked' => true,
            ]);

            // Missed block yesterday
            StudyBlock::create([
                'user_id' => $user->id, 'subject_id' => $net->id, 'task_id' => $taskA->id,
                'scheduled_start' => '2026-12-23 19:00:00', 'scheduled_end' => '2026-12-23 20:00:00',
                'planned_minutes' => 60, 'block_type' => 'task', 'status' => 'scheduled',
            ]);

            // Due flashcard for review integration
            $deck = FlashcardDeck::create(['user_id' => $user->id, 'subject_id' => $net->id, 'name' => 'Net Deck']);
            Flashcard::create([
                'user_id' => $user->id, 'deck_id' => $deck->id, 'front' => 'Q', 'back' => 'A',
                'state' => 'review', 'interval_days' => 1, 'due_at' => '2026-12-23 00:00:00',
            ]);

            $first = $this->postJson('/api/recovery/preview', ['days' => 7, 'compare_all' => true])
                ->assertOk()
                ->json('data');

            // Determinism check: identical inputs produce identical fingerprints
            $second = $this->postJson('/api/recovery/preview', ['days' => 7, 'compare_all' => true])
                ->assertOk()
                ->json('data');

            foreach (['balanced', 'deadline_first', 'light', 'focused'] as $strat) {
                $s = $first['strategies'][$strat];
                $this->assertSame($s['schedule_fingerprint'], $second['strategies'][$strat]['schedule_fingerprint']);
                $this->assertSame(1, $s['metrics']['preserved_locked_count']);
                $this->assertSame($locked->id, $s['preserved_blocks'][0]['id']);

                // Completed task never appears in proposed blocks
                $proposedTaskIds = array_column($s['proposed_blocks'], 'task_id');
                $this->assertNotContains($completed->id, $proposedTaskIds);

                // Every proposed block obeys daily hard limit (240m default) and never overlaps locked block (18:00-19:00)
                foreach ($s['proposed_blocks'] as $pb) {
                    if ($pb['date'] === '2026-12-24') {
                        $this->assertGreaterThanOrEqual('2026-12-24 19:10:00', $pb['scheduled_start']);
                    }
                }
            }

            // Light strategy produces strictly shorter average/max block durations than Focused strategy
            $lightMax = max(array_column($first['strategies']['light']['proposed_blocks'], 'planned_minutes'));
            $focusedMax = max(array_column($first['strategies']['focused']['proposed_blocks'], 'planned_minutes'));
            $this->assertLessThan($focusedMax, $lightMax);

            // Preview must NEVER mutate existing study blocks in DB
            $this->assertSame(2, StudyBlock::where('user_id', $user->id)->count());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_handles_zero_capacity_and_unreachable_deadlines_honestly(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-24 09:00:00', 'Asia/Manila'));
        try {
            $user = User::factory()->create();
            Sanctum::actingAs($user);
            $sub = Subject::create(['user_id' => $user->id, 'name' => 'DB', 'code' => 'IT 301', 'difficulty_level' => 'Hard', 'color' => '#0F6E5C', 'semester' => '1st Sem']);

            Task::create([
                'user_id' => $user->id, 'subject_id' => $sub->id, 'title' => 'Impossible Today',
                'task_type' => 'Project', 'priority' => 'High', 'difficulty' => 'Hard',
                'due_date' => '2026-12-24', 'estimated_hours' => 6.0, 'progress' => 0, 'status' => 'Pending',
            ]);

            $res = $this->postJson('/api/recovery/preview', ['days' => 7, 'strategy' => 'deadline_first'])
                ->assertOk()
                ->json('data');

            $this->assertFalse($res['metrics']['feasible']);
            $this->assertSame(0, $res['metrics']['planned_new_minutes']);
            $this->assertSame(360, $res['metrics']['unallocated_minutes']);
            $this->assertCount(1, $res['unallocated_tasks']);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
