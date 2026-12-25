<?php

namespace Tests\Feature;

use App\Models\Flashcard;
use App\Models\FlashcardDeck;
use App\Models\StudyAvailability;
use App\Models\StudyBlock;
use App\Models\StudySession;
use App\Models\Subject;
use App\Models\Task;
use App\Models\User;
use App\Services\AdaptiveSchedulerService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DecisionSupportPhase6CTest extends TestCase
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

    public function test_scenario_simulation_is_non_mutating_deterministic_and_isolates_users(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $sub = $this->makeSubject($user);
        $otherSub = $this->makeSubject($other, 'OT 101');

        $task = Task::create([
            'user_id' => $user->id,
            'subject_id' => $sub->id,
            'title' => 'Core Assignment',
            'task_type' => 'Assignment',
            'priority' => 'High',
            'difficulty' => 'Hard',
            'due_date' => CarbonImmutable::today()->addDays(2)->toDateString(),
            'estimated_hours' => 4.0,
            'progress' => 0,
            'status' => 'Pending',
        ]);

        $otherTask = Task::create([
            'user_id' => $other->id,
            'subject_id' => $otherSub->id,
            'title' => 'Private Task',
            'task_type' => 'Assignment',
            'priority' => 'Low',
            'difficulty' => 'Easy',
            'due_date' => CarbonImmutable::today()->addDays(2)->toDateString(),
            'estimated_hours' => 1.0,
            'progress' => 0,
            'status' => 'Pending',
        ]);

        for ($d = 1; $d <= 7; $d++) {
            StudyAvailability::create(['user_id' => $user->id, 'day_of_week' => $d, 'start_time' => '19:00:00', 'end_time' => '21:00:00']);
        }

        Sanctum::actingAs($user);

        // Cross-user task override rejected
        $this->postJson('/api/scenarios/simulate', [
            'days' => 7,
            'task_overrides' => [['task_id' => $otherTask->id, 'exclude' => true]],
        ])->assertStatus(422);

        // Hypothetical task + reduced capacity increases required minutes and produces overload/delta cleanly
        $sim = $this->postJson('/api/scenarios/simulate', [
            'days' => 7,
            'added_tasks' => [[
                'title' => 'Extra Project',
                'due_date' => CarbonImmutable::today()->addDays(3)->toDateString(),
                'estimated_hours' => 6.0,
            ]],
            'unavailable_dates' => [CarbonImmutable::today()->addDay()->toDateString()],
            'extra_review_minutes' => 60,
        ])->assertOk()->json();

        $this->assertTrue($sim['is_simulation']);
        $this->assertFalse($sim['mutated_records']);
        $this->assertSame(420, $sim['delta']['required_minutes']); // 6h + 60m
        $this->assertLessThan(0, $sim['delta']['usable_capacity_minutes']);

        // Strict non-mutation check
        $this->assertSame(1, Task::where('user_id', $user->id)->count());
        $this->assertSame(4.0, (float) $task->fresh()->estimated_hours);
        $this->assertSame(7, StudyAvailability::where('user_id', $user->id)->count());
        $this->assertSame(0, StudyBlock::where('user_id', $user->id)->count());

        // Zero capacity scenario returns null utilization cleanly
        $allDays = [];
        for ($i = 0; $i < 7; $i++) {
            $allDays[] = CarbonImmutable::today()->addDays($i)->toDateString();
        }
        $zero = $this->postJson('/api/scenarios/simulate', ['days' => 7, 'unavailable_dates' => $allDays])->assertOk()->json();
        $this->assertSame('No Available Capacity', $zero['simulated']['classification']);
        $this->assertNull($zero['simulated']['utilization_percent']);
    }

    public function test_scheduler_fingerprint_detects_due_card_identity_change_with_same_count(): void
    {
        $now = CarbonImmutable::parse('2026-12-24 10:00:00', 'Asia/Manila');
        $user = User::factory()->create();
        $sub = $this->makeSubject($user);
        $deck = FlashcardDeck::create(['user_id' => $user->id, 'subject_id' => $sub->id, 'name' => 'Deck']);

        $cardA = Flashcard::create([
            'user_id' => $user->id,
            'deck_id' => $deck->id,
            'front' => 'A',
            'back' => 'B',
            'state' => 'review',
            'interval_days' => 1,
            'due_at' => $now->subDay(),
            'version' => 1,
        ]);

        for ($d = 1; $d <= 7; $d++) {
            StudyAvailability::create(['user_id' => $user->id, 'day_of_week' => $d, 'start_time' => '18:00:00', 'end_time' => '21:00:00']);
        }

        $scheduler = app(AdaptiveSchedulerService::class);
        $fp1 = $scheduler->preview($user, $now, 7, true, $now)['fingerprint'];

        // Same due-card count (1), different card identity/version -> fingerprint MUST change
        $cardA->update(['version' => 2]);
        $fp2 = $scheduler->preview($user, $now, 7, true, $now)['fingerprint'];

        $this->assertNotSame($fp1, $fp2);
    }

    public function test_behavior_analytics_effort_threshold_and_weekly_reflection_isolation(): void
    {
        $user = User::factory()->create(['weekly_study_goal_hours' => 10]);
        $other = User::factory()->create();
        $sub = $this->makeSubject($user);
        $today = CarbonImmutable::today();

        // Create 5 comparable completed Assignments with estimated_hours=1.0 and actual linked duration (median 1.25x = 75m)
        $durations = [60, 70, 75, 80, 90];
        foreach ($durations as $i => $mins) {
            $t = Task::create([
                'user_id' => $user->id,
                'subject_id' => $sub->id,
                'title' => "Assignment {$i}",
                'task_type' => 'Assignment',
                'priority' => 'Medium',
                'difficulty' => 'Moderate',
                'due_date' => $today->subDays($i + 1)->toDateString(),
                'estimated_hours' => 1.0,
                'progress' => 100,
                'status' => 'Completed',
                'completed_at' => $today->subDays($i + 1)->setTime(18, 0),
            ]);

            StudySession::create([
                'user_id' => $user->id,
                'subject_id' => $sub->id,
                'task_id' => $t->id,
                'duration_minutes' => $mins,
                'session_date' => $today->subDays($i + 1)->toDateString(),
                'notes' => 'Linked session',
            ]);
        }

        // One elapsed study block + linked session vs separate unlinked session
        $block = StudyBlock::create([
            'user_id' => $user->id,
            'subject_id' => $sub->id,
            'scheduled_start' => $today->subDay()->setTime(10, 0),
            'scheduled_end' => $today->subDay()->setTime(11, 0),
            'planned_minutes' => 60,
            'block_type' => 'task',
            'status' => 'completed',
            'completed_at' => $today->subDay()->setTime(11, 0),
        ]);
        StudySession::create([
            'user_id' => $user->id,
            'subject_id' => $sub->id,
            'study_block_id' => $block->id,
            'duration_minutes' => 45,
            'session_date' => $today->subDay()->toDateString(),
        ]);

        Sanctum::actingAs($user);

        $behavior = $this->getJson('/api/analytics/behavior?days=30')->assertOk()->json();
        $this->assertArrayHasKey('learning', $behavior);
        $this->getJson('/api/analytics/behavior?days=30&include_learning=0')
            ->assertOk()->assertJsonMissingPath('learning')
            ->assertJsonPath('effort_estimation', $behavior['effort_estimation']);
        $this->assertTrue($behavior['effort_estimation']['has_sufficient_data']);
        $this->assertSame(1.25, $behavior['effort_estimation']['by_task_type'][0]['median_ratio']);
        $this->assertEquals(100.0, $behavior['completion_patterns']['on_time_rate_percent']);
        $this->assertSame(45, $behavior['planned_vs_actual']['actual_linked_minutes']);
        $this->assertEquals(75.0, $behavior['planned_vs_actual']['ratio_percent']);
        // Original estimate was never overwritten
        $this->assertSame(1.0, (float) Task::where('user_id', $user->id)->first()->estimated_hours);

        // Save private weekly reflection (upsert unique per user+week)
        $weekStart = $today->startOfWeek()->toDateString();
        $this->putJson('/api/weekly-review/reflection', [
            'week_start' => $today->startOfWeek()->addDays(2)->toDateString(),
            'went_well' => 'Closed 5 assignments on time.',
        ])->assertOk()->assertJsonPath('data.week_start', $weekStart);

        $this->putJson('/api/weekly-review/reflection', [
            'week_start' => $weekStart,
            'went_well' => 'Updated note.',
        ])->assertOk();

        $review = $this->getJson("/api/weekly-review?week_start={$weekStart}")->assertOk()->json();
        $this->assertSame('Updated note.', $review['reflection']['went_well']);

        // Other user cannot see first user's reflection
        Sanctum::actingAs($other);
        $otherReview = $this->getJson("/api/weekly-review?week_start={$weekStart}")->assertOk()->json();
        $this->assertSame('', $otherReview['reflection']['went_well']);

        // Recommendations gracefully work for empty user
        $recs = $this->getJson('/api/recommendations')->assertOk()->json('data');
        $this->assertNotEmpty($recs);
        $this->assertSame('availability', $recs[0]['type']);
    }
}
