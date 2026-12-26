<?php

namespace Tests\Feature;

use App\Models\Subject;
use App\Models\User;
use App\Models\WeeklyReflection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecurityHardeningPhase7Test extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_are_attached_to_responses(): void
    {
        $res = $this->get('/');
        $res->assertOk();
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $res->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $res->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $csp = (string) $res->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("worker-src 'self' blob:", $csp);
        $this->assertStringContainsString('https://*.ingest.us.sentry.io', $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
    }

    public function test_missing_build_assets_return_not_found_while_spa_routes_load(): void
    {
        $this->get('/build/assets/LoginPage-outdated.js')->assertNotFound();
        $this->get('/login')->assertOk()->assertSee('id="app"', false);
    }

    public function test_ephemeral_demo_accounts_are_isolated_and_prunable(): void
    {
        $demoA = $this->postJson('/api/demo/start')->assertCreated()->json();
        $demoB = $this->postJson('/api/demo/start')->assertCreated()->json();

        $this->assertNotSame($demoA['user']['id'], $demoB['user']['id']);
        $this->assertStringEndsWith('@studypilot.local', $demoA['user']['email']);
        $this->assertStringEndsWith('@studypilot.local', $demoB['user']['email']);

        // Demo A cannot access Demo B's subject
        $subB = Subject::where('user_id', $demoB['user']['id'])->firstOrFail();
        $this->withToken($demoA['token'])->getJson("/api/subjects/{$subB->id}")->assertNotFound();

        // Backdate Demo A and run demo:prune — removes ONLY Demo A, keeps Demo B and any real user
        $real = User::factory()->create(['email' => 'real@university.edu']);
        User::where('id', $demoA['user']['id'])->update(['created_at' => now()->subHours(30)]);

        $this->artisan('demo:prune', ['--hours' => 24])->assertSuccessful();

        $this->assertDatabaseMissing('users', ['id' => $demoA['user']['id']]);
        $this->assertDatabaseHas('users', ['id' => $demoB['user']['id']]);
        $this->assertDatabaseHas('users', ['id' => $real->id]);

        // Opportunistic pruning also cleans up expired demos when a new demo starts (for cron-less hosts)
        User::where('id', $demoB['user']['id'])->update(['created_at' => now()->subHours(26)]);
        $demoC = $this->postJson('/api/demo/start')->assertCreated()->json();
        $this->assertDatabaseMissing('users', ['id' => $demoB['user']['id']]);
        $this->assertDatabaseHas('users', ['id' => $demoC['user']['id']]);
        $this->assertDatabaseHas('users', ['id' => $real->id]);
    }

    public function test_account_export_excludes_secrets_and_delete_requires_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('secret1234')]);
        $other = User::factory()->create();
        WeeklyReflection::create([
            'user_id' => $user->id,
            'week_start_date' => '2026-12-21',
            'went_well' => 'My private note',
        ]);
        WeeklyReflection::create([
            'user_id' => $other->id,
            'week_start_date' => '2026-12-21',
            'went_well' => 'Other private note',
        ]);

        Sanctum::actingAs($user);

        $export = $this->getJson('/api/account/export')->assertOk();
        $raw = $export->getContent();
        $this->assertStringNotContainsString('secret1234', $raw);
        $this->assertStringNotContainsString('"password"', $raw);
        $this->assertStringNotContainsString('Other private note', $raw);
        $this->assertStringContainsString('My private note', $raw);

        // Wrong password rejected
        $this->deleteJson('/api/account', ['current_password' => 'wrongpass'])->assertStatus(422);
        $this->assertDatabaseHas('users', ['id' => $user->id]);

        // Correct password deletes user and cascades reflections while keeping other user intact
        $this->deleteJson('/api/account', ['current_password' => 'secret1234'])->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('weekly_reflections', ['user_id' => $user->id]);
        $this->assertDatabaseHas('users', ['id' => $other->id]);
    }

    public function test_rate_limit_buckets_are_isolated_per_endpoint(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        Sanctum::actingAs($user);

        // Background sync traffic must never consume lower-limit buckets on other endpoints
        for ($i = 0; $i < 12; $i++) {
            $this->getJson('/api/sync/state')->assertOk();
        }

        $this->postJson('/api/achievements/check')->assertOk();
        $this->postJson('/api/planner/preview', ['days' => 7])->assertOk();

        // Email resend enforces its own 3/min bucket independently without affecting sync
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/email/verification-notification')->assertOk();
        }
        $this->postJson('/api/email/verification-notification')
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        // Sync state remains completely unaffected even while email-verify-resend is throttled
        $this->getJson('/api/sync/state')->assertOk();
    }
}
