<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Role;
use App\Models\RolePermission;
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
        $roles = $organization->run(fn() => Role::query()->with('rolePermissions')->get()->keyBy('slug'));

        $rolePermissionKeys = fn(?Role $role) => $role
            ?->rolePermissions
            ->map(fn(RolePermission $rolePermission) => $rolePermission->permission->value)
            ->values()
            ->all() ?? [];

        $members = $organization->users()
            ->orderBy('name')
            ->get()
            ->map(function ($user) use ($roles, $rolePermissionKeys) {
                $role = $roles->get($user->pivot->role);

                return [
                    'id'          => $user->id,
                    'name'        => $user->name,
                    'email'       => $user->email,
                    'role'        => $role?->label() ?? $user->pivot->role,
                    'permissions' => $rolePermissionKeys($role),
                ];
            })
            ->values();

        $pendingInvitations = OrganizationInvitation::query()
            ->where('organization_id', $organization->id)
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->with('inviter')
            ->latest('id')
            ->get()
            ->map(function (OrganizationInvitation $invitation) use ($roles, $rolePermissionKeys) {
                $role = $roles->get($invitation->role);

                return [
                    'id'          => $invitation->id,
                    'email'       => $invitation->email,
                    'role'        => $role !== null && !$role->is_invite_only ? $role->label() : 'Custom',
                    'permissions' => $rolePermissionKeys($role),
                    'invitedBy'   => $invitation->inviter->name,
                    'createdAt'   => $invitation->created_at->toFormattedDateString(),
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
