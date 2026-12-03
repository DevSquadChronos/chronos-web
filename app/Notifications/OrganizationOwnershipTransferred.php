<?php

declare(strict_types = 1);

namespace App\Notifications;

use App\Enums\QueuePriority;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\Queue;

#[Queue(QueuePriority::GeneralNotification->value)]
class OrganizationOwnershipTransferred extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly Organization $organization,
        private readonly User $previousOwner,
        private readonly User $newOwner,
        private readonly bool $isNewOwner,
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
        $subject = $this->isNewOwner
            ? __("You're now the owner of :organization", ['organization' => $this->organization->name])
            : __('You transferred ownership of :organization', ['organization' => $this->organization->name]);

        return new MailMessage()
            ->subject($subject)
            ->markdown('mail.organization-ownership-transferred', [
                'organizationName'  => $this->organization->name,
                'previousOwnerName' => $this->previousOwner->name,
                'newOwnerName'      => $this->newOwner->name,
                'isNewOwner'        => $this->isNewOwner,
                'url'               => $this->organization->dashboardUrl(),
            ]);
    }
}
