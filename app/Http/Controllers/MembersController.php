<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Members\GetMemberDetail;
use App\Actions\Members\ListActiveMembers;
use App\Actions\Members\ListPendingInvitations;
use App\Enums\OrganizationPermission;
use App\Http\Requests\Members\IndexRequest;
use App\Http\Resources\OrganizationPermissionResource;
use App\Http\Resources\RoleOptionResource;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class MembersController
{
    use AuthorizesRequests;

    public function index(IndexRequest $request, ListActiveMembers $listActiveMembers, ListPendingInvitations $listPendingInvitations): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('viewMembers', $organization);

        /** @var Collection<string, Role> $roles */
        $roles = $organization->run(fn() => Role::query()->with('rolePermissions')->get()->keyBy('slug'));

        $actor = auth()->user();

        $membersFilters = $request->membersFilters();
        $pendingFilters = $request->pendingFilters();

        return Inertia::render('members', [
            'members' => $listActiveMembers->handle(
                $organization,
                $roles,
                $actor,
                $membersFilters['search'],
                $membersFilters['role'],
                $membersFilters['sort'],
            ),
            'membersFilters'     => $membersFilters,
            'pendingInvitations' => $listPendingInvitations->handle(
                $organization,
                $roles,
                $pendingFilters['search'],
                $pendingFilters['role'],
                $pendingFilters['invitedBy'],
                $pendingFilters['sort'],
            ),
            'pendingFilters' => $pendingFilters,
            'roles'          => RoleOptionResource::collection($roles->sortBy('slug')->values())->resolve(),
            'permissions'    => OrganizationPermissionResource::collection(OrganizationPermission::cases())->resolve(),
            'canCreateRole'  => auth()->user()->can('create', Role::class),
        ]);
    }

    public function show(User $user, GetMemberDetail $getMemberDetail): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $membership = OrganizationUser::query()->forMember($organization, $user)->firstOrFail();

        $this->authorize('viewMemberDetail', [$organization, $membership]);

        return Inertia::render(
            'members/show',
            $getMemberDetail->handle($organization, $user, $membership, auth()->user())
        );
    }
}
