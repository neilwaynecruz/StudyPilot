<?php

namespace Tests\Feature;

use App\Models\Subject;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LiveSyncStateTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_state_runs_in_one_query_and_only_changes_affected_domains(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $other = User::factory()->create();

        Sanctum::actingAs($user);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $initial = $this->getJson('/api/sync/state')->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(1, $queries, 'Sync state must execute in a single SQL round-trip.');
        $v1 = $initial->json('versions');

        // Another user's writes must never alter this user's sync stamps
        Subject::create([
            'user_id' => $other->id,
            'name' => 'Other User Subject',
            'code' => 'OTH 101',
            'difficulty_level' => 'Easy',
            'color' => '#176A58',
            'semester' => '1st Semester 2026-2027',
        ]);
        $this->assertSame($v1, $this->getJson('/api/sync/state')->assertOk()->json('versions'));

        // Verifying email updates ONLY the account stamp
        $user->markEmailAsVerified();
        $v2 = $this->getJson('/api/sync/state')->assertOk()->json('versions');
        $this->assertNotSame($v1['account'], $v2['account']);
        $this->assertSame($v1['subjects'], $v2['subjects']);
        $this->assertSame($v1['tasks'], $v2['tasks']);

        // Creating a subject & task updates only subjects and tasks stamps
        $sub = Subject::create([
            'user_id' => $user->id,
            'name' => 'Networking',
            'code' => 'IT 304',
            'difficulty_level' => 'Hard',
            'color' => '#176A58',
            'semester' => '1st Semester 2026-2027',
        ]);
        Task::create([
            'user_id' => $user->id,
            'subject_id' => $sub->id,
            'title' => 'Subnetting Lab',
            'task_type' => 'Assignment',
            'priority' => 'High',
            'difficulty' => 'Hard',
            'due_date' => now()->addDays(2)->toDateString(),
            'estimated_hours' => 2,
            'progress' => 0,
            'status' => 'Pending',
        ]);

        $v3 = $this->getJson('/api/sync/state')->assertOk()->json('versions');
        $this->assertSame($v2['account'], $v3['account']);
        $this->assertNotSame($v2['subjects'], $v3['subjects']);
        $this->assertNotSame($v2['tasks'], $v3['tasks']);
        $this->assertSame($v2['learning'], $v3['learning']);

        // Dismissing a recommendation updates the learning stamp so other devices hide it too
        $this->postJson('/api/recommendations/state', [
            'recommendation_key' => 'sync-test-rec-1',
            'status' => 'dismissed',
        ])->assertOk();
        $v4 = $this->getJson('/api/sync/state')->assertOk()->json('versions');
        $this->assertNotSame($v3['learning'], $v4['learning']);
    }

    public function test_version_keyed_dashboard_cache_serves_warm_hits_in_one_query_and_busts_on_write(): void
    {
        $user = User::factory()->create();
        $sub = Subject::create([
            'user_id' => $user->id,
            'name' => 'Algorithms',
            'code' => 'CS 201',
            'difficulty_level' => 'Hard',
            'color' => '#176A58',
            'semester' => '1st Semester 2026-2027',
        ]);
        Sanctum::actingAs($user);

        // First call populates version-keyed cache
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('overview.total_tasks', 0);

        // Second unchanged call hits cache in a single SQL stamp query
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('overview.total_tasks', 0);
        $cachedQueries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(1, $cachedQueries);

        // Creating a task changes the sync stamp and immediately busts the cache
        Task::create([
            'user_id' => $user->id,
            'subject_id' => $sub->id,
            'title' => 'Dynamic Programming Lab',
            'task_type' => 'Assignment',
            'priority' => 'High',
            'difficulty' => 'Hard',
            'due_date' => now()->addDays(2)->toDateString(),
            'estimated_hours' => 3,
            'progress' => 0,
            'status' => 'Pending',
        ]);

        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('overview.total_tasks', 1);
    }

    public function test_tasks_and_study_sessions_support_backward_compatible_limit_pagination(): void
    {
        $user = User::factory()->create();
        $sub = Subject::create([
            'user_id' => $user->id,
            'name' => 'Databases',
            'code' => 'IT 301',
            'difficulty_level' => 'Moderate',
            'color' => '#176A58',
            'semester' => '1st Semester 2026-2027',
        ]);
        for ($i = 1; $i <= 12; $i++) {
            Task::create([
                'user_id' => $user->id,
                'subject_id' => $sub->id,
                'title' => "Task {$i}",
                'task_type' => 'Assignment',
                'priority' => 'Medium',
                'difficulty' => 'Moderate',
                'due_date' => now()->addDays($i)->toDateString(),
                'estimated_hours' => 1,
                'progress' => 0,
                'status' => 'Pending',
            ]);
            $user->studySessions()->create([
                'subject_id' => $sub->id,
                'duration_minutes' => 30,
                'session_date' => now()->toDateString(),
            ]);
        }

        Sanctum::actingAs($user);

        // Without limit: returns all 12 items (backward-compatible)
        $this->getJson('/api/tasks')->assertOk()->assertJsonCount(12, 'data')->assertJsonPath('meta.has_more', false);

        // With limit=10: returns 10 items + accurate meta
        $this->getJson('/api/tasks?limit=10')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 12)
            ->assertJsonPath('meta.loaded', 10)
            ->assertJsonPath('meta.has_more', true);

        // Study sessions limit=10 preserves full balance totals (12 * 30 = 360 min)
        $this->getJson('/api/study-sessions?limit=10')
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 12)
            ->assertJsonPath('meta.has_more', true)
            ->assertJsonPath('balance.weekly_minutes', 360);
    }

    public function test_sync_state_returns_304_not_modified_when_etag_matches_and_200_after_write(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $first = $this->getJson('/api/sync/state')->assertOk();
        $etag = (string) $first->headers->get('ETag');
        $this->assertNotSame('', $etag);

        // Matching If-None-Match short-circuits to 304 with empty body
        $unchanged = $this->withHeader('If-None-Match', $etag)->getJson('/api/sync/state');
        $unchanged->assertStatus(304);
        $this->assertSame('', $unchanged->getContent());

        // Writing a subject rotates the ETag and returns 200 with updated versions
        Subject::create([
            'user_id' => $user->id,
            'name' => 'Operating Systems',
            'code' => 'CS 305',
            'difficulty_level' => 'Hard',
            'color' => '#176A58',
            'semester' => '1st Semester 2026-2027',
        ]);

        $changed = $this->withHeader('If-None-Match', $etag)->getJson('/api/sync/state')->assertOk();
        $this->assertNotSame($etag, (string) $changed->headers->get('ETag'));
    }

    public function test_dashboard_file_cache_hit_preserves_json_arrays_under_laravel_13_unserialize(): void
    {
        $previousStore = config('cache.default');
        config(['cache.default' => 'file']);

        try {
            $user = User::factory()->create();
            Sanctum::actingAs($user);

            // First call populates file cache; second call deserializes from disk (allowed_classes => false)
            $this->getJson('/api/dashboard')->assertOk();
            $cached = $this->getJson('/api/dashboard')->assertOk()->json();

            foreach (['today_priorities', 'today_blocks', 'upcoming_deadlines', 'subject_health', 'recent_notifications'] as $key) {
                $this->assertIsArray($cached[$key], "{$key} must remain a JSON array after file-cache round-trip.");
                $this->assertTrue(array_is_list($cached[$key]), "{$key} must serialize as a JSON list, not an object.");
            }
        } finally {
            config(['cache.default' => $previousStore]);
        }
    }

    public function test_achievement_check_handles_already_inserted_milestones_idempotently(): void
    {
        $user = User::factory()->create([
            'name' => 'Alex Rivera',
            'program' => 'BS IT',
            'semester' => '1st Semester 2026-2027',
            'milestones_started_at' => now()->subDay(),
        ]);
        Sanctum::actingAs($user);

        // Two back-to-back achievement checks must stay idempotent with zero 1062 duplicate key errors
        $this->postJson('/api/achievements/check')->assertOk();
        $this->postJson('/api/achievements/check')->assertOk();

        $this->assertSame(
            1,
            $user->achievements()->where('slug', 'new_beginning')->count()
        );
    }
}
