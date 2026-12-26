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
}
