<?php

declare(strict_types = 1);

namespace App\Actions\Invitations;

use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Http\Request;

readonly class CompletePendingInvitation
{
    public function __construct(private AcceptOrganizationInvitation $accept) {}

    public function handle(Request $request, User $user): bool
    {
        $invitation = $this->pendingInvitationFor($request, $user);

        if (is_null($invitation)) {
            return false;
        }

        $this->accept->handle($invitation, $user);

        return true;
    }

    /**
     * The invitation whose token the session holds, while it is still pending and addressed to this user.
     */
    private function pendingInvitationFor(Request $request, User $user): ?OrganizationInvitation
    {
        $token = $request->session()->pull('pending_invitation_token');

        if (is_null($token)) {
            return null;
        }

        $invitation = OrganizationInvitation::query()->where('token', $token)->first();

        $isForThisUser = $invitation?->isPending() === true
            && str($invitation->email)->lower()->exactly(str($user->email)->lower());

        return $isForThisUser ? $invitation : null;
    }
}
