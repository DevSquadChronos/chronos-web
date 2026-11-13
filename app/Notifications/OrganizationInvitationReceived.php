<?php

declare(strict_types = 1);

namespace App\Notifications;

use App\Enums\QueuePriority;
use App\Models\OrganizationInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Support\Str;

#[Queue(QueuePriority::GeneralNotification->value)]
#[DeleteWhenMissingModels]
class OrganizationInvitationReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly OrganizationInvitation $invitation,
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
        $this->invitation->loadMissing(['organization', 'inviter']);

        $organization = $this->invitation->organization;
        $roleName     = $organization->roles()->where('slug', $this->invitation->role)->value('name');

        return new MailMessage()
            ->subject("You've been invited to join {$organization->name}")
            ->markdown('mail.organization-invitation', [
                'organizationName'     => $organization->name,
                'organizationInitials' => $this->initials($organization->name),
                'roleName'             => is_string($roleName) ? $roleName : Str::headline($this->invitation->role),
                'inviterName'          => $this->invitation->inviter->name,
                'inviterEmail'         => $this->invitation->inviter->email,
                'expiresInDays'        => (int) config('invitations.expires_in_days'),
                'url'                  => $this->acceptUrl,
            ]);
    }

    private function initials(string $name): string
    {
        return Str::of($name)
            ->explode(' ')
            ->filter()
            ->take(2)
            ->map(fn(string $word): string => Str::upper(Str::substr($word, 0, 1)))
            ->implode('');
    }
}
