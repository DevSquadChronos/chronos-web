<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreInvitationRequest;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Role;
use App\Notifications\OrganizationInvitationReceived;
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

        $role = $this->resolveRole($organization, $request);

        foreach ($request->validated('emails') as $email) {
            $invitation = OrganizationInvitation::create([
                'organization_id' => $organization->id,
                'email'           => $email,
                'role'            => $role,
                'invited_by'      => $request->user()->id,
                'token'           => OrganizationInvitation::generateToken(),
                'expires_at'      => now()->addDays((int) config('invitations.expires_in_days')),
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

    public function destroy(OrganizationInvitation $invitation): RedirectResponse
    {
        $this->authorize('delete', $invitation);

        $invitation->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation cancelled.')]);

        return back();
    }

    private function resolveRole(Organization $organization, StoreInvitationRequest $request): string
    {
        $role = $request->string('role')->value();

        if ($role !== 'custom') {
            return $role;
        }

        return $organization->run(function () use ($request) {
            $name = trim($request->string('custom_role_name')->value());

            $customRole = Role::create([
                'name' => $name,
                'slug' => Role::generateUniqueSlug($name),
            ]);

            foreach ($request->array('permissions') as $permission) {
                $customRole->rolePermissions()->create(['permission' => $permission]);
            }

            return $customRole->slug;
        });
    }
}
