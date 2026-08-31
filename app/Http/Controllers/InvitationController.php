<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreInvitationRequest;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Notifications\OrganizationInvitationReceived;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;

class InvitationController
{
    use AuthorizesRequests;

    public function store(StoreInvitationRequest $request): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $isCustom          = $request->string('role')->value() === 'custom';
        $role              = $isCustom ? DefaultOrganizationRoles::CUSTOM : $request->string('role')->value();
        $customPermissions = $isCustom ? $request->array('permissions') : null;

        foreach ($request->validated('emails') as $email) {
            $invitation = OrganizationInvitation::create([
                'organization_id'    => $organization->id,
                'email'              => $email,
                'role'               => $role,
                'custom_permissions' => $customPermissions,
                'invited_by'         => $request->user()->id,
                'token'              => OrganizationInvitation::generateToken(),
                'expires_at'         => now()->addDays((int) config('invitations.expires_in_days')),
            ]);

            $acceptUrl = URL::signedRoute('invitations.accept', ['token' => $invitation->token]);

            Notification::route('mail', $email)
                ->notify(new OrganizationInvitationReceived($organization, $acceptUrl));
        }

        $message = count($request->validated('emails')) > 1
            ? __('Invitations sent.')
            : __('Invitation sent.');

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    public function resend(OrganizationInvitation $invitation): RedirectResponse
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
            'token'        => OrganizationInvitation::generateToken(),
            'expires_at'   => now()->addDays((int) config('invitations.expires_in_days')),
            'last_sent_at' => now(),
        ]);

        $acceptUrl = URL::signedRoute('invitations.accept', ['token' => $invitation->token]);

        Notification::route('mail', $invitation->email)
            ->notify(new OrganizationInvitationReceived($organization, $acceptUrl));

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
