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

        if ($invitation === null || !$invitation->isPending()) {
            return Inertia::render('invitations/invalid');
        }

        $existingUser = User::query()->where('email', $invitation->email)->first();
        $authUser     = $request->user();

        if ($existingUser !== null) {
            if ($authUser !== null && $authUser->id === $existingUser->id) {
                $accept->handle($invitation, $authUser);

                return to_route('home');
            }

            if ($authUser !== null) {
                return Inertia::render('invitations/mismatch', ['email' => $invitation->email]);
            }

            $request->session()->put('pending_invitation_token', $invitation->token);

            return to_route('login');
        }

        $request->session()->put('pending_invitation_token', $invitation->token);

        return to_route('register');
    }
}
