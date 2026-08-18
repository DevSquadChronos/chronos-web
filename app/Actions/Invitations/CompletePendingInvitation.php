<?php

declare(strict_types = 1);

namespace App\Actions\Invitations;

use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CompletePendingInvitation
{
    public function __construct(private readonly AcceptOrganizationInvitation $accept) {}

    public function handle(Request $request, User $user): bool
    {
        $token = $request->session()->pull('pending_invitation_token');

        if ($token === null) {
            return false;
        }

        $invitation = OrganizationInvitation::query()->where('token', $token)->first();

        if ($invitation === null || !$invitation->isPending()) {
            return false;
        }

        if (Str::lower($invitation->email) !== Str::lower($user->email)) {
            return false;
        }

        $this->accept->handle($invitation, $user);

        return true;
    }
}
