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
class OrganizationOwnershipTransferred extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly Organization $organization,
        private readonly string $previousOwnerName,
        private readonly string $newOwnerName,
        private readonly bool $isNewOwner,
        private readonly bool $previousOwnerDeletedAccount = false,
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

        $subject = $this->isNewOwner
            ? __("You're now the owner of :organization", ['organization' => $organizationName])
            : __('You transferred ownership of :organization', ['organization' => $organizationName]);

        return new MailMessage()
            ->subject($subject)
            ->markdown('mail.organization-ownership-transferred', [
                'organizationName'            => $organizationName,
                'previousOwnerName'           => $this->previousOwnerName,
                'newOwnerName'                => $this->newOwnerName,
                'isNewOwner'                  => $this->isNewOwner,
                'previousOwnerDeletedAccount' => $this->previousOwnerDeletedAccount,
                'url'                         => $this->organization->dashboardUrl(),
            ]);
    }
}
