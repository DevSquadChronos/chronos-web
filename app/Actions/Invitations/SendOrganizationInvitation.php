<?php

declare(strict_types = 1);

namespace App\Actions\Invitations;

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Notifications\OrganizationInvitationReceived;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

class SendOrganizationInvitation
{
    public function handle(Organization $organization, OrganizationInvitation $invitation): void
    {
        $acceptUrl = URL::signedRoute('invitations.accept', ['token' => $invitation->token]);

        Notification::route('mail', $invitation->email)
            ->notify(new OrganizationInvitationReceived($organization, $acceptUrl)->locale(app()->getLocale()));
    }
}
