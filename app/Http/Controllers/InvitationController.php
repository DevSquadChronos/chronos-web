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

        $role = $this->resolveRole($organization, $request->validated());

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

    /**
     * @param  array{role: string, custom_role_name?: string, permissions?: array<int, string>}  $data
     */
    private function resolveRole(Organization $organization, array $data): string
    {
        if ($data['role'] !== 'custom') {
            return $data['role'];
        }

        return $organization->run(function () use ($data) {
            $name = trim($data['custom_role_name']);

            $role = Role::create([
                'name'           => $name,
                'slug'           => Role::generateUniqueSlug($name),
                'is_invite_only' => false,
            ]);

            foreach ($data['permissions'] as $permission) {
                $role->rolePermissions()->create(['permission' => $permission]);
            }

            return $role->slug;
        });
    }
}
