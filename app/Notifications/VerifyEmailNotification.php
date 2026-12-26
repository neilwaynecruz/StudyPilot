<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

class VerifyEmailNotification extends Notification
{
    use Queueable;

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hash = sha1((string) $notifiable->getEmailForVerification());
        $signedApiUrl = URL::temporarySignedRoute(
            'api.verification.verify',
            Carbon::now()->addMinutes(60),
            [
                'id' => $notifiable->getKey(),
                'hash' => $hash,
            ],
            absolute: false
        );

        parse_str((string) parse_url($signedApiUrl, PHP_URL_QUERY), $query);
        $baseUrl = rtrim((string) config('app.url'), '/');
        $spaUrl = "{$baseUrl}/verify-email?".http_build_query([
            'id' => $notifiable->getKey(),
            'hash' => $hash,
            'expires' => $query['expires'] ?? '',
            'signature' => $query['signature'] ?? '',
        ]);

        $mail = (new MailMessage)
            ->subject('Verify your StudyPilot email')
            ->view(
                ['mail.studypilot-action', 'mail.studypilot-action-text'],
                [
                    'subjectLine' => 'Verify your StudyPilot email',
                    'preheader' => 'Confirm your email address for StudyPilot within 60 minutes.',
                    'category' => 'Email verification',
                    'heading' => 'Confirm your email address',
                    'recipientName' => (string) ($notifiable->name ?: 'there'),
                    'intro' => 'Thanks for setting up your StudyPilot workspace. Confirm your email address below so password resets and account updates reach you reliably.',
                    'actionLabel' => 'Verify email address',
                    'actionUrl' => $spaUrl,
                    'accountEmail' => (string) $notifiable->getEmailForVerification(),
                    'expiryNote' => '60 minutes',
                    'securityNote' => 'Signed link unique to your account.',
                    'outro' => 'If you did not create a StudyPilot account, you can safely ignore this email.',
                ]
            );
        $mail->actionUrl = $spaUrl;

        return $mail;
    }
}
