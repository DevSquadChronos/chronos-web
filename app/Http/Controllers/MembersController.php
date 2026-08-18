<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationUser;
use App\Models\OrganizationUserPermissionOverride;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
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

        $actor = auth()->user();

        $members = $organization->users()
            ->orderBy('name')
            ->paginate(15, ['*'], 'membersPage')
            ->onEachSide(1)
            ->through(function ($user) use ($roles, $rolePermissionKeys, $actor, $organization) {
                $role = $roles->get($user->pivot->role);

                return [
                    'id'          => $user->id,
                    'name'        => $user->name,
                    'email'       => $user->email,
                    'role'        => $role?->label() ?? $user->pivot->role,
                    'permissions' => $rolePermissionKeys($role),
                    'canView'     => $actor->can('viewMemberDetail', [$organization, $user->pivot]),
                ];
            })
            ->withQueryString();

        $pendingInvitations = OrganizationInvitation::query()
            ->where('organization_id', $organization->id)
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->with('inviter')
            ->latest('id')
            ->paginate(15, ['*'], 'pendingPage')
            ->onEachSide(1)
            ->through(function (OrganizationInvitation $invitation) use ($roles, $rolePermissionKeys) {
                $role = $roles->get($invitation->role);

                return [
                    'id'          => $invitation->id,
                    'email'       => $invitation->email,
                    'role'        => $role?->label() ?? $invitation->role,
                    'permissions' => $rolePermissionKeys($role),
                    'invitedBy'   => $invitation->inviter->name,
                    'createdAt'   => $invitation->created_at->toFormattedDateString(),
                ];
            })
            ->withQueryString();

        return Inertia::render('members', [
            'members'            => $members,
            'pendingInvitations' => $pendingInvitations,
            'roles'              => $roles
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
            'canCreateRole' => auth()->user()->can('create', Role::class),
        ]);
    }

    public function show(User $user): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $membership = OrganizationUser::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $this->authorize('viewMemberDetail', [$organization, $membership]);

        $actor   = auth()->user();
        $canEdit = $actor->can('updateMemberRole', [$organization, $membership]);

        $lockedReason = match (true) {
            $membership->role === DefaultOrganizationRoles::OWNER => 'owner',
            $membership->user_id === $actor->id                   => 'self',
            default                                               => null,
        };

        $role = $organization->run(fn() => Role::query()->with('rolePermissions')->where('slug', $membership->role)->first());

        $assignableRoles = $organization->run(
            fn() => Role::query()->orderBy('slug')->get()
        );

        $overrides = OrganizationUserPermissionOverride::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->get()
            ->keyBy(fn(OrganizationUserPermissionOverride $override) => $override->permission->value);

        return Inertia::render('members/show', [
            'member' => [
                'id'    => $user->id,
                'name'  => $user->name,
                'email' => $user->email,
                'role'  => $membership->role,
            ],
            'canEdit'      => $canEdit,
            'lockedReason' => $lockedReason,
            'roles'        => $assignableRoles
                ->map(fn(Role $assignableRole) => ['value' => $assignableRole->slug, 'label' => $assignableRole->label()])
                ->values(),
            'permissions' => collect(OrganizationPermission::cases())
                ->map(function (OrganizationPermission $permission) use ($role, $overrides) {
                    $override = $overrides->get($permission->value);

                    return [
                        'key'         => $permission->value,
                        'label'       => $permission->label(),
                        'description' => $permission->description(),
                        'granted'     => $override !== null ? $override->granted : ($role?->hasPermission($permission) ?? false),
                        'overridden'  => $override !== null,
                    ];
                })
                ->values(),
        ]);
    }
}
