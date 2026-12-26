<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SubjectHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentProgressPhase75Test extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_is_silent_and_recompleting_a_task_does_not_count_twice(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 24)->setTime(12, 0));
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $subject = $this->subject($user);
        $task = $this->task($user, $subject, true);

        $baseline = $this->postJson('/api/achievements/check')->assertOk()
            ->assertJsonPath('newly_earned', [])->json('achievements');
        $this->assertGreaterThanOrEqual(40, count($baseline));
        $this->assertTrue(collect($baseline)->firstWhere('slug', 'first_task_completed')['unlocked']);

        $weekBefore = $this->getJson('/api/weekly-review')->assertOk()->json('milestones_unlocked');
        $this->postJson("/api/tasks/{$task}/toggle-complete")->assertOk();
        $reopened = $this->getJson('/api/achievements')->assertOk()->json('achievements');
        $first = collect($reopened)->firstWhere('slug', 'first_task_completed');
        $this->assertFalse($first['unlocked']);
        $this->assertSame(0, $first['progress']);
        $this->assertNull($first['achieved_at']);
        $analytics = $this->getJson('/api/analytics')->assertOk()->json('achievements');
        $this->assertFalse(collect($analytics)->firstWhere('slug', 'first_task_completed')['unlocked']);
        $this->assertLessThan($weekBefore, $this->getJson('/api/weekly-review')->assertOk()->json('milestones_unlocked'));

        $this->postJson("/api/tasks/{$task}/toggle-complete")->assertOk();
        $this->assertSame(1, $user->achievements()->where('slug', 'first_task_completed')->count());
        $progress = $this->postJson('/api/achievements/check')->assertOk()
            ->assertJsonPath('newly_earned', [])->json('achievements');
        $this->assertTrue(collect($progress)->firstWhere('slug', 'first_task_completed')['unlocked']);
        $this->assertSame(1, collect($progress)->firstWhere('slug', 'five_tasks')['progress']);

        foreach (range(1, 4) as $number) {
            $this->task($user, $subject, true);
        }

        $earned = $this->postJson('/api/achievements/check')->assertOk()->json('newly_earned');
        $this->assertContains('five_tasks', array_column($earned, 'slug'));
        $this->postJson('/api/achievements/check')->assertOk()->assertJsonPath('newly_earned', []);
        $this->assertSame(1, $user->achievements()->where('slug', 'five_tasks')->count());

        $user->tasks()->whereKey($task)->delete();
        $catalog = $this->getJson('/api/achievements')->assertOk()->json('achievements');
        $this->assertFalse(collect($catalog)->firstWhere('slug', 'five_tasks')['unlocked']);
        $this->assertSame(4, collect($catalog)->firstWhere('slug', 'five_tasks')['progress']);
        $this->assertSame(1, $user->achievements()->where('slug', 'five_tasks')->count());
    }

    public function test_focus_save_retries_and_qualified_study_days_use_real_distinct_dates(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 24)->setTime(12, 0));
        $user = User::factory()->create(['weekly_study_goal_hours' => 1]);
        Sanctum::actingAs($user);
        $subject = $this->subject($user);
        $this->postJson('/api/achievements/check')->assertOk();

        $payload = ['subject_id' => $subject, 'session_date' => '2026-12-24', 'duration_minutes' => 0, 'focus_session_id' => Str::uuid()->toString()];
        $this->postJson('/api/study-sessions', $payload)->assertUnprocessable()->assertJsonValidationErrors('duration_minutes');
        $payload['duration_minutes'] = 15;
        $created = $this->postJson('/api/study-sessions', $payload)->assertCreated()->json('data.id');
        $this->postJson('/api/study-sessions', $payload)->assertOk()->assertJsonPath('data.id', $created);
        $this->assertSame(1, $user->studySessions()->count());

        foreach (['2026-12-24', '2026-12-23', '2026-12-22'] as $day) {
            $this->postJson('/api/study-sessions', ['subject_id' => $subject, 'session_date' => $day, 'duration_minutes' => 15])->assertCreated();
        }

        $result = $this->postJson('/api/achievements/check')->assertOk()->assertJsonPath('study_days', 3)->json();
        $this->assertContains('first_focus', array_column($result['newly_earned'], 'slug'));
        $this->assertContains('three_days', array_column($result['newly_earned'], 'slug'));
        $this->assertSame(1, collect($result['achievements'])->firstWhere('slug', 'five_focus')['progress']);

        $user->update(['weekly_study_goal_hours' => 4]);
        $this->travel(7)->days();

        $this->getJson('/api/weekly-review?week_start=2026-12-21')->assertOk()
            ->assertJsonPath('study.weekly_goal_minutes', 60);
        $this->getJson('/api/weekly-review?week_start=2026-12-14')->assertOk()
            ->assertJsonPath('study.goal_attainment_percent', null);
    }

    public function test_achievement_check_preserves_a_weekly_goal_recorded_during_the_save(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 24)->setTime(12, 0));
        $user = User::factory()->create(['weekly_study_goal_hours' => 14]);
        Sanctum::actingAs($user);

        $recordedGoal = [
            'user_id' => $user->id,
            'week_start' => '2026-12-21',
            'goal_minutes' => 60,
            'reached_at' => '2026-12-24 11:30:00',
        ];
        $inserted = false;
        DB::connection()->beforeExecuting(function (string $sql) use ($recordedGoal, &$inserted): void {
            if (! $inserted && preg_match('/^insert into [`"]weekly_study_goals[`"]/i', $sql)) {
                $inserted = true;
                DB::table('weekly_study_goals')->insert($recordedGoal);
            }
        });

        $achievements = $this->getJson('/api/achievements')->assertOk()->json('achievements');

        $this->assertDatabaseCount('weekly_study_goals', 1);
        $this->assertDatabaseHas('weekly_study_goals', $recordedGoal);
        $this->assertTrue(collect($achievements)->firstWhere('slug', 'first_week_goal')['unlocked']);
    }

    public function test_private_reflections_and_preferences_are_account_scoped(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 24)->setTime(12, 0));
        $student = User::factory()->create();
        $other = User::factory()->create();
        Sanctum::actingAs($student);

        $this->patchJson('/api/profile/engagement', [
            'milestone_celebrations' => false,
            'onboarding_dismissed' => true,
            'study_reminders' => false,
            'weekly_progress_summaries' => false,
            'name' => 'Ignore unauthorized fields',
        ])->assertOk()
            ->assertJsonPath('user.milestone_celebrations', false)
            ->assertJsonPath('user.onboarding_dismissed', true)
            ->assertJsonPath('user.study_reminders', false)
            ->assertJsonPath('user.weekly_progress_summaries', false)
            ->assertJsonPath('user.name', $student->name);

        $this->postJson('/api/achievements/check')->assertOk();
        $this->putJson('/api/weekly-review/reflection', [
            'week_start' => '2026-12-21', 'challenges' => '学学学学学',
        ])->assertOk();
        $brief = $this->postJson('/api/achievements/check')->assertOk()->json('achievements');
        $this->assertSame(0, collect($brief)->firstWhere('slug', 'first_reflection')['progress']);

        foreach (['I reviewed the material.', 'I plan to review another section.'] as $reflection) {
            $this->putJson('/api/weekly-review/reflection', [
                'week_start' => '2026-12-21',
                'challenges' => $reflection,
            ])->assertOk();
        }

        $items = $this->postJson('/api/achievements/check')->assertOk()
            ->assertJsonPath('newly_earned', [])->json('achievements');
        $this->assertTrue(collect($items)->firstWhere('slug', 'first_reflection')['unlocked']);
        $this->assertSame(1, collect($items)->firstWhere('slug', 'four_reflections')['progress']);

        Sanctum::actingAs($other);

        $this->getJson('/api/me')->assertOk()
            ->assertJsonPath('user.milestone_celebrations', true)
            ->assertJsonPath('user.onboarding_dismissed', false);
        $items = $this->postJson('/api/achievements/check')->assertOk()->json('achievements');
        $this->assertSame(0, collect($items)->firstWhere('slug', 'first_reflection')['progress']);
        $this->assertSame(0, $other->achievements()->count());
    }

    public function test_dashboard_counts_overdue_once_and_keeps_archived_study_time(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 24)->setTime(12, 0));
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $subject = $this->subject($user);
        $overdue = $this->task($user, $subject, false);
        $this->task($user, $subject, false);
        $user->tasks()->whereKey($overdue)->update([
            'status' => 'In Progress', 'progress' => 25, 'due_date' => '2026-12-23',
        ]);

        $archived = $user->subjects()->create(['name' => 'Archived', 'code' => 'OLD', 'difficulty_level' => 'Easy', 'archived_at' => now()]);
        $user->studySessions()->create(['subject_id' => $archived->id, 'duration_minutes' => 30, 'session_date' => '2026-12-24']);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('overview.study_minutes_this_week', 30)
            ->assertJsonPath('overview.tasks_due_tomorrow', 1)
            ->assertJsonPath('charts.task_status.Overdue', 1)
            ->assertJsonPath('charts.task_status.In Progress', 0)
            ->assertJsonPath('charts.task_status.Pending', 1);
        $this->getJson('/api/weekly-review')->assertOk()->assertJsonPath('study.total_minutes', 30);
        $student = $user->fresh();
        $subjectModel = $student->subjects()->findOrFail($subject);
        $student->tasks()->update(['status' => 'Completed', 'progress' => 100]);
        $health = app(SubjectHealthService::class)->evaluate($subjectModel);
        $this->assertSame('All the tasks you added for this subject are complete.', $health['explanation']);

        $this->postJson('/api/tasks', ['subject_id' => $subject])->assertUnprocessable()
            ->assertJsonPath('errors.due_date.0', 'Choose a due date for this task.');
        $this->postJson('/api/tasks', [
            'subject_id' => $subject, 'title' => 'Valid title', 'task_type' => 'Assignment',
            'priority' => 'Medium', 'difficulty' => 'Moderate', 'due_date' => '2026-12-25',
            'subtasks' => [str_repeat('a', 201)],
        ])->assertUnprocessable()->assertJsonValidationErrors('subtasks.0');
    }

    public function test_only_scheduled_reviews_count_and_retries_do_not_unlock_twice(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $subject = $this->subject($user);
        $deck = $this->postJson('/api/flashcard-decks', ['subject_id' => $subject, 'name' => 'Review'])->assertCreated()->json('data.id');
        $card = $this->postJson('/api/flashcards', ['deck_id' => $deck, 'front' => 'Question', 'back' => 'Answer'])->assertCreated()->json('data');
        $this->postJson('/api/achievements/check')->assertOk();

        $free = $this->postJson('/api/reviews/sessions', ['mode' => 'free', 'deck_id' => $deck])->assertCreated()->json('session.id');
        $this->postJson("/api/reviews/sessions/{$free}/submit", [
            'flashcard_id' => $card['id'], 'rating' => 'good', 'idempotency_key' => 'phase75-free',
        ])->assertOk();

        $items = $this->postJson('/api/achievements/check')->assertOk()->json('achievements');
        $this->assertSame(0, collect($items)->firstWhere('slug', 'first_review')['progress']);

        $scheduled = $this->postJson('/api/reviews/sessions', ['mode' => 'scheduled', 'deck_id' => $deck])->assertCreated()->json('session.id');
        $payload = ['flashcard_id' => $card['id'], 'rating' => 'good', 'idempotency_key' => 'phase75-scheduled', 'expected_version' => $card['version']];
        $this->postJson("/api/reviews/sessions/{$scheduled}/submit", $payload)->assertOk()->assertJsonPath('duplicate', false);
        $this->postJson("/api/reviews/sessions/{$scheduled}/submit", $payload)->assertOk()->assertJsonPath('duplicate', true);

        $result = $this->postJson('/api/achievements/check')->assertOk()->json();
        $this->assertContains('first_review', array_column($result['newly_earned'], 'slug'));
        $this->assertSame(1, collect($result['achievements'])->firstWhere('slug', 'ten_reviews')['progress']);
        $this->postJson('/api/achievements/check')->assertOk()->assertJsonPath('newly_earned', []);
    }

    private function subject(User $user): int
    {
        return $user->subjects()->create([
            'name' => 'Linguistics ñ',
            'code' => 'LING',
            'difficulty_level' => 'Moderate',
            'color' => '#176A58',
        ])->id;
    }

    private function task(User $user, int $subject, bool $complete): int
    {
        return $user->tasks()->create([
            'subject_id' => $subject,
            'title' => 'Read chapter',
            'task_type' => 'Assignment',
            'priority' => 'Medium',
            'difficulty' => 'Moderate',
            'due_date' => '2026-12-25',
            'status' => $complete ? 'Completed' : 'Pending',
            'progress' => $complete ? 100 : 0,
            'completed_at' => $complete ? now() : null,
        ])->id;
    }
}
