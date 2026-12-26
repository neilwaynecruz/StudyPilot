<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PasswordResetAndEmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_and_reset_password_updates_password_and_revokes_tokens(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'student@university.edu',
            'password' => Hash::make('oldpassword123'),
        ]);
        $user->createToken('old-device');
        $this->assertSame(1, $user->tokens()->count());

        // Neutral response even for non-existent email (no enumeration)
        $this->postJson('/api/forgot-password', ['email' => 'missing@university.edu'])
            ->assertOk()
            ->assertJsonPath('message', 'If an account matches that email, we sent a password reset link.');
        Notification::assertNothingSent();

        // Valid user receives ResetPasswordNotification pointing to /reset-password
        $this->postJson('/api/forgot-password', ['email' => 'student@university.edu'])
            ->assertOk();

        $capturedToken = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $n) use ($user, &$capturedToken): bool {
            $capturedToken = $n->token;
            $mail = $n->toMail($user);

            return str_contains($mail->actionUrl, '/reset-password?token=');
        });
        $this->assertNotNull($capturedToken);

        // Wrong token rejected cleanly with 422
        $this->postJson('/api/reset-password', [
            'token' => 'invalid-token',
            'email' => 'student@university.edu',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertStatus(422);

        // Valid token resets password and revokes all existing Sanctum tokens
        $this->postJson('/api/reset-password', [
            'token' => $capturedToken,
            'email' => 'student@university.edu',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertOk();

        $user->refresh();
        $this->assertTrue(Hash::check('newpassword123', $user->password));
        $this->assertSame(0, $user->tokens()->count());

        // Reusing the same token fails
        $this->postJson('/api/reset-password', [
            'token' => $capturedToken,
            'email' => 'student@university.edu',
            'password' => 'anotherpass123',
            'password_confirmation' => 'anotherpass123',
        ])->assertStatus(422);
    }

    public function test_registration_sends_verification_and_signed_link_verifies_user(): void
    {
        Notification::fake();

        $reg = $this->postJson('/api/register', [
            'name' => 'Alex Rivera',
            'email' => 'alex@university.edu',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated();

        $reg->assertJsonPath('user.is_email_verified', false);
        $user = User::where('email', 'alex@university.edu')->firstOrFail();

        Notification::assertSentTo($user, VerifyEmailNotification::class, function (VerifyEmailNotification $n) use ($user): bool {
            $mail = $n->toMail($user);

            return str_contains($mail->actionUrl, '/verify-email?');
        });

        // Resend works for unverified authenticated user
        Sanctum::actingAs($user);
        $this->postJson('/api/email/verification-notification')->assertOk();
        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 2);

        // Signed verification URL marks email verified
        $hash = sha1($user->getEmailForVerification());
        $signed = URL::temporarySignedRoute('api.verification.verify', now()->addMinutes(30), [
            'id' => $user->id,
            'hash' => $hash,
        ]);

        // Tampered signature rejected
        $this->getJson($signed.'tampered')->assertStatus(403);

        // Valid signature verifies email without exposing unnecessary profile PII
        $this->getJson($signed)
            ->assertOk()
            ->assertJsonPath('user.is_email_verified', true)
            ->assertJsonMissingPath('user.email')
            ->assertJsonMissingPath('user.name');

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_ephemeral_demo_users_are_pre_verified_and_never_trigger_emails(): void
    {
        Notification::fake();

        $res = $this->postJson('/api/demo/start')->assertCreated();
        $res->assertJsonPath('user.is_email_verified', true);

        $demoEmail = $res->json('user.email');
        $this->postJson('/api/forgot-password', ['email' => $demoEmail])->assertOk();

        Notification::assertNothingSent();
    }

    public function test_relative_signed_verification_works_across_proxy_schemes_and_handles_missing_user(): void
    {
        $user = User::factory()->create([
            'email' => 'proxy@university.edu',
            'email_verified_at' => null,
        ]);

        // Generate verification link exactly as VerifyEmailNotification does (relative signature)
        $mail = (new VerifyEmailNotification)->toMail($user);
        parse_str((string) parse_url($mail->actionUrl, PHP_URL_QUERY), $q);
        $this->assertArrayHasKey('expires', $q);
        $this->assertArrayHasKey('signature', $q);

        // Web fallback /email/verify/{id}/{hash} redirects cleanly into /verify-email with params intact
        $webFallback = $this->get("/email/verify/{$q['id']}/{$q['hash']}?expires={$q['expires']}&signature={$q['signature']}");
        $webFallback->assertRedirect();
        $this->assertStringContainsString('/verify-email?', (string) $webFallback->headers->get('Location'));
        $this->assertStringContainsString("signature={$q['signature']}", (string) $webFallback->headers->get('Location'));

        // Verify over a different HTTPS host/scheme (simulating Render TLS proxy) — succeeds with relative signature
        $this->getJson(
            "https://studypilot-demo.onrender.com/api/email/verify/{$q['id']}/{$q['hash']}?expires={$q['expires']}&signature={$q['signature']}"
        )->assertOk()->assertJsonPath('user.is_email_verified', true);

        // Deleting the user returns a friendly 404 message instead of raw "Not Found"
        $deletedId = $user->id;
        $user->delete();
        $this->getJson(
            "https://studypilot-demo.onrender.com/api/email/verify/{$deletedId}/{$q['hash']}?expires={$q['expires']}&signature={$q['signature']}"
        )
            ->assertNotFound()
            ->assertJsonPath('message', 'This verification link is no longer valid because the account could not be found.');
    }
}
