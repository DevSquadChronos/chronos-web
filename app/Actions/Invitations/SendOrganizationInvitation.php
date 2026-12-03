<?php

declare(strict_types = 1);

namespace App\Actions\Invitations;

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Notifications\OrganizationInvitationReceived;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

class SendOrganizationInvitation
{
    /**
     * A new token and expiry, shared by a first invitation and a resend so both open a fresh acceptance window.
     *
     * @return array{token: string, expires_at: CarbonImmutable}
     */
    public function freshTokenAttributes(): array
    {
        return [
            'token'      => OrganizationInvitation::generateToken(),
            'expires_at' => now()->addDays((int) config('invitations.expires_in_days')),
        ];
    }

    public function handle(Organization $organization, OrganizationInvitation $invitation): void
    {
        $acceptUrl = URL::signedRoute('invitations.accept', ['token' => $invitation->token]);

        Notification::route('mail', $invitation->email)
            ->notify(new OrganizationInvitationReceived($organization, $acceptUrl));
    }
}
