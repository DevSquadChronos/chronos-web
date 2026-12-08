<?php

declare(strict_types = 1);

namespace App\Actions\Invitations;

use App\Models\OrganizationInvitation;
use Carbon\CarbonImmutable;

class GenerateInvitationToken
{
    /**
     * A new token and expiry, shared by a first invitation and a resend so both open a fresh acceptance window.
     *
     * @return array{token: string, expires_at: CarbonImmutable}
     */
    public function handle(): array
    {
        return [
            'token'      => OrganizationInvitation::generateToken(),
            'expires_at' => now()->addDays((int) config('invitations.expires_in_days')),
        ];
    }
}
