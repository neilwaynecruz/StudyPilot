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

        return (new MailMessage)
            ->subject('Reset your StudyPilot password')
            ->greeting("Hi {$notifiable->name},")
            ->line('We received a request to reset the password for your StudyPilot account.')
            ->action('Reset password', $url)
            ->line("This link expires in {$expireMinutes} minutes.")
            ->line('If you did not ask for this, you can safely ignore this email.');
    }
}
