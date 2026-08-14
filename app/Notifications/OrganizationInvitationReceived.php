<?php

declare(strict_types = 1);

namespace App\Notifications;

use App\Models\Organization;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrganizationInvitationReceived extends Notification
{
    public function __construct(
        private readonly Organization $organization,
        private readonly string $acceptUrl,
    ) {}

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
            ->subject("You've been invited to join {$this->organization->name}")
            ->line("You've been invited to join {$this->organization->name} on " . config('app.name') . '.')
            ->action('Accept invitation', $this->acceptUrl)
            ->line('This invitation link will expire, so accept it soon.');
    }
}
