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
                    'heading' => 'Reset your password',
                    'recipientName' => (string) ($notifiable->name ?: 'there'),
                    'intro' => 'We received a request to reset the password for your StudyPilot account. Click the button below to choose a new password.',
                    'actionLabel' => 'Reset password',
                    'actionUrl' => $url,
                    'expiryNote' => "This link expires in {$expireMinutes} minutes and can only be used once.",
                    'outro' => 'If you did not ask for this, you can safely ignore this email.',
                ]
            );
        $mail->actionUrl = $url;

        return $mail;
    }
}
