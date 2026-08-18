<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Enums\OrganizationPermission;
use App\Http\Resources\MemberDetailResource;
use App\Http\Resources\MemberPermissionResource;
use App\Http\Resources\MemberResource;
use App\Http\Resources\OrganizationPermissionResource;
use App\Http\Resources\PendingInvitationResource;
use App\Http\Resources\RoleOptionResource;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationUser;
use App\Models\OrganizationUserPermissionOverride;
use App\Models\Role;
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

        $actor = auth()->user();

        $members = $organization->users()
            ->orderBy('name')
            ->paginate(15, ['*'], 'membersPage')
            ->onEachSide(1)
            ->through(fn($user) => new MemberResource($user, $roles, $actor, $organization)->resolve())
            ->withQueryString();

        $pendingInvitations = OrganizationInvitation::query()
            ->where('organization_id', $organization->id)
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->with('inviter')
            ->latest('id')
            ->paginate(15, ['*'], 'pendingPage')
            ->onEachSide(1)
            ->through(fn(OrganizationInvitation $invitation) => new PendingInvitationResource($invitation, $roles)->resolve())
            ->withQueryString();

        return Inertia::render('members', [
            'members'            => $members,
            'pendingInvitations' => $pendingInvitations,
            'roles'              => RoleOptionResource::collection($roles->sortBy('slug')->values()),
            'permissions'        => OrganizationPermissionResource::collection(OrganizationPermission::cases()),
            'canCreateRole'      => auth()->user()->can('create', Role::class),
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

        /** @var Collection<string, OrganizationUserPermissionOverride> $overrides */
        $overrides = OrganizationUserPermissionOverride::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->get()
            ->keyBy(fn(OrganizationUserPermissionOverride $override) => $override->permission->value);

        return Inertia::render('members/show', [
            'member'       => new MemberDetailResource($user, $membership),
            'canEdit'      => $canEdit,
            'lockedReason' => $lockedReason,
            'roles'        => RoleOptionResource::collection($assignableRoles),
            'permissions'  => collect(OrganizationPermission::cases())
                ->map(fn(OrganizationPermission $permission) => (new MemberPermissionResource($permission, $role, $overrides))->resolve())
                ->values(),
        ]);
    }
}
