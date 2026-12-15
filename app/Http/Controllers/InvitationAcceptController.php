<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Invitations\AcceptOrganizationInvitation;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class InvitationAcceptController
{
    public function __invoke(
        Request $request,
        string $token,
        AcceptOrganizationInvitation $accept,
    ): InertiaResponse | RedirectResponse {
        $invitation = OrganizationInvitation::query()->where('token', $token)->first();

        if (is_null($invitation) || !$invitation->isPending()) {
            return Inertia::render('invitations/invalid');
        }

        return $this->respondToPendingInvitation($request, $invitation, $accept);
    }

    /**
     * Someone without an account registers first, a guest with an account signs in first; either way the token waits
     * in the session. A signed-in member accepts only an invitation sent to their own email.
     */
    private function respondToPendingInvitation(Request $request, OrganizationInvitation $invitation, AcceptOrganizationInvitation $accept): InertiaResponse | RedirectResponse
    {
        $existingUser = User::firstWhere('email', $invitation->email);
        $authUser     = $request->user();

        if (is_null($existingUser) || is_null($authUser)) {
            $request->session()->put('pending_invitation_token', $invitation->token);

            return to_route(is_null($existingUser) ? 'register' : 'login');
        }

        if ($authUser->id !== $existingUser->id) {
            return Inertia::render('invitations/mismatch', ['email' => $invitation->email]);
        }

        $accept->handle($invitation, $authUser);

        return to_route('home');
    }
}
