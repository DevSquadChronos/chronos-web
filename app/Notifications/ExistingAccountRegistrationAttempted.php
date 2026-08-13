<?php

declare(strict_types = 1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent synchronously, like Fortify's own VerifyEmail notification, so a
 * duplicate registration attempt takes about as long to respond as a
 * genuinely new one.
 */
class ExistingAccountRegistrationAttempted extends Notification
{
    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return new MailMessage()
            ->subject('Someone tried to register with your email')
            ->line('Someone just tried to create an account using this email address, which is already registered.')
            ->line('If that was you, you can log in or reset your password below.')
            ->action('Log in', route('login'))
            ->line('If you did not attempt this, no action is needed — your account is safe.');
    }
}
