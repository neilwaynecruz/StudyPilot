<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TwoFactorAuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TwoFactorAndAvatarTest extends TestCase
{
    use RefreshDatabase;

    public function test_totp_setup_confirm_login_challenge_recovery_and_disable_flow(): void
    {
        $user = User::factory()->create([
            'email' => 'student@university.edu',
            'password' => Hash::make('password123'),
        ]);

        /** @var TwoFactorAuthService $totp */
        $totp = app(TwoFactorAuthService::class);

        Sanctum::actingAs($user);

        // Wrong password blocks setup
        $this->postJson('/api/two-factor/setup', ['current_password' => 'wrongpass'])
            ->assertStatus(422);

        // Setup returns secret & otpauth URL without enabling 2FA yet
        $setup = $this->postJson('/api/two-factor/setup', ['current_password' => 'password123'])
            ->assertOk()
            ->assertJsonStructure(['secret', 'otpauth_url']);

        $secret = (string) $setup->json('secret');
        $this->assertStringStartsWith('otpauth://totp/', (string) $setup->json('otpauth_url'));
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());

        // Bad code rejected on confirm
        $this->postJson('/api/two-factor/confirm', ['code' => '000000'])
            ->assertStatus(422);

        // Valid code enables 2FA and returns 8 one-time recovery codes
        $validCode = $totp->generateCode($secret);
        $previous = $user->createToken('previous')->accessToken;
        $confirm = $this->postJson('/api/two-factor/confirm', ['code' => $validCode])
            ->assertOk()
            ->assertJsonPath('user.two_factor_enabled', true)
            ->assertJsonPath('user.two_factor_recovery_codes_remaining', 8);

        $recoveryCodes = $confirm->json('recovery_codes');
        $this->assertModelMissing($previous);
        $this->assertCount(8, $recoveryCodes);

        // Once active, setup/confirm cannot silently overwrite 2FA or regenerate codes without password
        $this->postJson('/api/two-factor/setup', ['current_password' => 'password123'])
            ->assertStatus(422);
        $this->postJson('/api/two-factor/confirm', ['code' => $totp->generateCode($secret, time() + 60)])
            ->assertStatus(422);
        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        // Secrets must never leak in /api/me or /api/account/export
        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.two_factor_enabled', true)
            ->assertJsonMissingPath('user.two_factor_secret')
            ->assertJsonMissingPath('user.two_factor_recovery_codes');

        $export = $this->getJson('/api/account/export')->assertOk()->getContent();
        $this->assertStringNotContainsString($secret, (string) $export);
        $this->assertStringNotContainsString($recoveryCodes[0], (string) $export);

        // Login now returns a challenge token instead of a Sanctum token
        $login = $this->postJson('/api/login', [
            'email' => 'student@university.edu',
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonPath('requires_two_factor', true)
            ->assertJsonMissingPath('token');

        $challengeToken = (string) $login->json('challenge_token');
        $pending = $totp->createChallengeToken($user->fresh());

        // Replaying the already-used confirm code within the same 30s window is blocked
        $this->postJson('/api/two-factor/challenge', [
            'challenge_token' => $challengeToken,
            'code' => $validCode,
        ])->assertStatus(422);

        // A valid recovery code signs in and is consumed (remaining 8 -> 7)
        $this->postJson('/api/two-factor/challenge', [
            'challenge_token' => $challengeToken,
            'recovery_code' => $recoveryCodes[0],
        ])->assertOk()
            ->assertJsonPath('used_recovery_code', true)
            ->assertJsonPath('user.two_factor_recovery_codes_remaining', 7)
            ->assertJsonStructure(['token', 'user']);

        $this->assertNull($totp->parseChallengeToken($pending));

        // Reusing the same challenge token fails
        $this->postJson('/api/two-factor/challenge', [
            'challenge_token' => $challengeToken,
            'recovery_code' => $recoveryCodes[1],
        ])->assertStatus(422);

        // Reusing the consumed recovery code on a fresh challenge fails
        $login2 = $this->postJson('/api/login', [
            'email' => 'student@university.edu',
            'password' => 'password123',
        ])->assertOk();

        $this->postJson('/api/two-factor/challenge', [
            'challenge_token' => $login2->json('challenge_token'),
            'recovery_code' => $recoveryCodes[0],
        ])->assertStatus(422);

        // Fresh TOTP code for next time slice passes (simulate next slice via verify window +1)
        $nextSliceCode = $totp->generateCode($secret, time() + 30);
        $this->postJson('/api/two-factor/challenge', [
            'challenge_token' => $login2->json('challenge_token'),
            'code' => $nextSliceCode,
        ])->assertOk()
            ->assertJsonPath('used_recovery_code', false)
            ->assertJsonStructure(['token', 'user']);

        // Regenerate recovery codes invalidates old ones
        Sanctum::actingAs($user->fresh());
        $regen = $this->postJson('/api/two-factor/recovery-codes', ['current_password' => 'password123'])
            ->assertOk()
            ->assertJsonPath('user.two_factor_recovery_codes_remaining', 8);
        $this->assertNotEquals($recoveryCodes, $regen->json('recovery_codes'));

        // Disable requires current password
        $this->deleteJson('/api/two-factor', ['current_password' => 'wrong'])
            ->assertStatus(422);

        $this->deleteJson('/api/two-factor', ['current_password' => 'password123'])
            ->assertOk()
            ->assertJsonPath('user.two_factor_enabled', false);

        // Login returns token directly again
        $this->postJson('/api/login', [
            'email' => 'student@university.edu',
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonStructure(['token', 'user'])
            ->assertJsonMissingPath('requires_two_factor');
    }

    public function test_ephemeral_demo_account_cannot_enable_two_factor(): void
    {
        $demo = User::factory()->create([
            'email' => 'demo-abc123@studypilot.local',
            'password' => Hash::make('password123'),
        ]);

        Sanctum::actingAs($demo);

        $this->postJson('/api/two-factor/setup', ['current_password' => 'password123'])
            ->assertStatus(422);
    }

    public function test_avatar_upload_validation_persistence_and_removal(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        // Create a real 64x64 PNG in memory
        $img = imagecreatetruecolor(64, 64);
        $green = imagecolorallocate($img, 39, 106, 85);
        imagefill($img, 0, 0, $green);
        ob_start();
        imagepng($img);
        $pngBytes = (string) ob_get_clean();
        imagedestroy($img);

        $validDataUri = 'data:image/png;base64,'.base64_encode($pngBytes);

        // Reject SVG / XSS payloads
        $svgPayload = 'data:image/svg+xml;base64,'.base64_encode('<svg onload="alert(1)"></svg>');
        $this->putJson('/api/profile/avatar', ['avatar_data' => $svgPayload])
            ->assertStatus(422);

        // Reject spoofed MIME with non-image bytes
        $fakePng = 'data:image/png;base64,'.base64_encode('<script>alert(1)</script>');
        $this->putJson('/api/profile/avatar', ['avatar_data' => $fakePng])
            ->assertStatus(422);

        // Check the actual image, not just its claimed type or header.
        $this->putJson('/api/profile/avatar', ['avatar_data' => str_replace('image/png', 'image/jpeg', $validDataUri)])
            ->assertUnprocessable();
        $this->putJson('/api/profile/avatar', ['avatar_data' => 'data:image/png;base64,'.base64_encode(substr($pngBytes, 0, 32))])
            ->assertUnprocessable();
        $stored = $this->putJson('/api/profile/avatar', ['avatar_data' => 'data:image/png;base64,'.base64_encode($pngBytes.'discarded')])
            ->assertOk()->json('user.avatar_url');
        $this->assertStringStartsWith('data:image/png;base64,', $stored);
        $clean = base64_decode(explode(',', $stored)[1], true);
        $this->assertStringNotContainsString('discarded', $clean);
        $this->assertSame($green, imagecolorat(imagecreatefromstring($clean), 0, 0));

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.avatar_url', $stored);

        // Also accept multipart file upload
        $uploaded = UploadedFile::fake()->createWithContent('avatar.png', $pngBytes);
        $this->put('/api/profile/avatar', ['avatar' => $uploaded], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('user.avatar_url', $stored);

        // Remove avatar cleanly
        $this->deleteJson('/api/profile/avatar')
            ->assertOk()
            ->assertJsonPath('user.avatar_url', null);

        $this->assertNull($user->fresh()->avatar_data);
    }
}
