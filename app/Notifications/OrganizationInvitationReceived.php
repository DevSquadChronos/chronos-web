<?php

declare(strict_types = 1);

namespace App\Notifications;

use App\Enums\QueuePriority;
use App\Models\Organization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\Queue;

#[Queue(QueuePriority::GeneralNotification->value)]
class OrganizationInvitationReceived extends Notification implements ShouldQueue
{
    use Queueable;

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
        $organizationName = $this->organization->name;

        return new MailMessage()
            ->subject(__("You've been invited to join :organization", ['organization' => $organizationName]))
            ->markdown('mail.organization-invitation', [
                'organizationName' => $organizationName,
                'expiresInDays'    => (int) config('invitations.expires_in_days'),
                'url'              => $this->acceptUrl,
            ]);
    }
}
