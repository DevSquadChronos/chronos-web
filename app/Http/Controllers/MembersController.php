<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Role;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class MembersController
{
    use AuthorizesRequests;

    public function index(): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('viewMembers', $organization);

        /** @var Collection<string, Role> $roles */
        $roles = $organization->run(fn() => Role::query()->get()->keyBy('slug'));

        $members = $organization->users()
            ->orderBy('name')
            ->get()
            ->map(fn($user) => [
                'id'    => $user->id,
                'name'  => $user->name,
                'email' => $user->email,
                'role'  => $roles->get($user->pivot->role)?->label() ?? $user->pivot->role,
            ])
            ->values();

        $pendingInvitations = OrganizationInvitation::query()
            ->where('organization_id', $organization->id)
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->with('inviter')
            ->latest('id')
            ->get()
            ->map(function (OrganizationInvitation $invitation) use ($roles) {
                $role = $roles->get($invitation->role);

                return [
                    'id'        => $invitation->id,
                    'email'     => $invitation->email,
                    'role'      => $role !== null && !$role->is_invite_only ? $role->label() : 'Custom',
                    'invitedBy' => $invitation->inviter->name,
                    'createdAt' => $invitation->created_at->toFormattedDateString(),
                ];
            })
            ->values();

        return Inertia::render('members', [
            'members'            => $members,
            'pendingInvitations' => $pendingInvitations,
            'roles'              => $roles
                ->reject(fn(Role $role) => $role->is_invite_only)
                ->sortBy('slug')
                ->values()
                ->map(fn(Role $role) => [
                    'value' => $role->slug,
                    'label' => $role->label(),
                ]),
            'permissions' => collect(OrganizationPermission::cases())
                ->map(fn(OrganizationPermission $permission) => [
                    'key'         => $permission->value,
                    'label'       => $permission->label(),
                    'description' => $permission->description(),
                ]),
        ]);
    }
}
