<?php

declare(strict_types = 1);

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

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
            ->subject(__('Someone tried to register with your email'))
            ->markdown('mail.existing-account', [
                'firstName' => $notifiable instanceof User ? $notifiable->firstName() : '',
                'loginUrl'  => route('login'),
                'resetUrl'  => route('password.request'),
            ]);
    }
}
