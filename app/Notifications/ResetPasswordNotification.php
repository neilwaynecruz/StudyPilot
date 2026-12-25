<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly string $token) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $baseUrl = rtrim((string) config('app.url'), '/');
        $email = urlencode((string) $notifiable->getEmailForPasswordReset());
        $url = "{$baseUrl}/reset-password?token={$this->token}&email={$email}";
        $expireMinutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        $mail = (new MailMessage)
            ->subject('Reset your StudyPilot password')
            ->view(
                ['mail.studypilot-action', 'mail.studypilot-action-text'],
                [
                    'subjectLine' => 'Reset your StudyPilot password',
                    'preheader' => "Use this link within {$expireMinutes} minutes to choose a new StudyPilot password.",
                    'category' => 'Account security',
                    'heading' => 'Reset your password',
                    'recipientName' => (string) ($notifiable->name ?: 'there'),
                    'intro' => 'We received a request to reset the password for your StudyPilot workspace. Select the button below to set a new password.',
                    'actionLabel' => 'Reset password',
                    'actionUrl' => $url,
                    'accountEmail' => (string) $notifiable->getEmailForPasswordReset(),
                    'expiryNote' => "{$expireMinutes} minutes (single use)",
                    'securityNote' => 'Resetting signs out all other active devices.',
                    'outro' => 'If you did not request a password reset, you can safely ignore this email — your password will stay unchanged.',
                ]
            );
        $mail->actionUrl = $url;

        return $mail;
    }
}
