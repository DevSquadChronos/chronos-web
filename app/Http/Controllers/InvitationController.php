<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Invitations\GenerateInvitationToken;
use App\Actions\Invitations\SendOrganizationInvitation;
use App\Http\Requests\StoreInvitationRequest;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class InvitationController
{
    use AuthorizesRequests;

    public function store(StoreInvitationRequest $request, SendOrganizationInvitation $sendInvitation, GenerateInvitationToken $generateInvitationToken): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        foreach ($request->validated('emails') as $email) {
            $invitation = OrganizationInvitation::create([
                'organization_id' => $organization->id,
                'email'           => $email,
                'role'            => $request->validated('role'),
                'invited_by'      => $request->user()->id,
                ...$generateInvitationToken->handle(),
            ]);

            $sendInvitation->handle($organization, $invitation);
        }

        $message = count($request->validated('emails')) > 1
            ? __('Invitations sent.')
            : __('Invitation sent.');

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    public function resend(OrganizationInvitation $invitation, SendOrganizationInvitation $sendInvitation, GenerateInvitationToken $generateInvitationToken): RedirectResponse
    {
        $this->authorize('resend', $invitation);

        if ($invitation->isAccepted()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('This invitation has already been accepted.')]);

            return back();
        }

        if (!$invitation->canBeResent()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Please wait a moment before resending.')]);

            return back();
        }

        /** @var Organization $organization */
        $organization = tenant();

        $invitation->update([
            ...$generateInvitationToken->handle(),
            'last_sent_at' => now(),
        ]);

        $sendInvitation->handle($organization, $invitation);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation resent.')]);

        return back();
    }

    public function destroy(OrganizationInvitation $invitation): RedirectResponse
    {
        $this->authorize('delete', $invitation);

        $invitation->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation cancelled.')]);

        return back();
    }
}
