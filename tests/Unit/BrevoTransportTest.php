<?php

namespace Tests\Unit;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class BrevoTransportTest extends TestCase
{
    public function test_brevo_mailer_sends_standard_v3_https_payload_for_branded_notifications(): void
    {
        config([
            'mail.default' => 'brevo',
            'mail.mailers.brevo.key' => 'xkeysib-test-secret-key',
            'mail.from.address' => 'sender@gmail.com',
            'mail.from.name' => 'StudyPilot',
            'app.url' => 'https://studypilot-rffk.onrender.com',
        ]);
        Mail::purge('brevo');

        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<msg-123@brevo.com>'], 201),
        ]);

        $user = new User([
            'name' => 'Maya Santos',
            'email' => 'maya@university.edu',
        ]);
        $user->id = 42;

        $user->notify(new ResetPasswordNotification('test-token-abc'));
        $user->notify(new VerifyEmailNotification);

        Http::assertSentCount(2);

        Http::assertSent(function (HttpRequest $req): bool {
            $data = $req->data();

            return $req->url() === 'https://api.brevo.com/v3/smtp/email'
                && $req->hasHeader('api-key', 'xkeysib-test-secret-key')
                && $data['sender']['email'] === 'sender@gmail.com'
                && $data['sender']['name'] === 'StudyPilot'
                && $data['to'][0]['email'] === 'maya@university.edu'
                && $data['subject'] === 'Reset your StudyPilot password'
                && str_contains((string) $data['htmlContent'], 'https://studypilot-rffk.onrender.com/reset-password?token=test-token-abc')
                && str_contains((string) $data['textContent'], 'Reset password:');
        });

        Http::assertSent(function (HttpRequest $req): bool {
            $data = $req->data();

            return $data['subject'] === 'Verify your StudyPilot email'
                && str_contains((string) $data['htmlContent'], 'https://studypilot-rffk.onrender.com/verify-email?')
                && str_contains((string) $data['textContent'], 'Verify email address:');
        });
    }

    public function test_brevo_mailer_throws_clear_exception_when_api_key_missing_or_rejected(): void
    {
        config([
            'mail.default' => 'brevo',
            'mail.mailers.brevo.key' => '',
            'mail.from.address' => 'sender@gmail.com',
            'mail.from.name' => 'StudyPilot',
        ]);
        Mail::purge('brevo');

        try {
            Mail::raw('Test message', fn ($m) => $m->to('to@example.com')->subject('Hi'));
            $this->fail('Expected TransportException for missing BREVO_API_KEY.');
        } catch (TransportException $e) {
            $this->assertStringContainsString('BREVO_API_KEY', $e->getMessage());
        }

        config(['mail.mailers.brevo.key' => 'xkeysib-invalid']);
        Mail::purge('brevo');

        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::response(['message' => 'Key not found'], 401),
        ]);

        try {
            Mail::raw('Test message', fn ($m) => $m->to('to@example.com')->subject('Hi'));
            $this->fail('Expected TransportException for HTTP 401.');
        } catch (TransportException $e) {
            $this->assertStringContainsString('401', $e->getMessage());
            $this->assertStringContainsString('Key not found', $e->getMessage());
        }
    }
}
