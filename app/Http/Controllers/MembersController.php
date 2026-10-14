<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Members\GetMemberDetail;
use App\Actions\Members\ListMemberGitRemoteEvents;
use App\Actions\Members\ListMemberUsbDeviceEvents;
use App\Actions\Members\ListUsbVolumeFiles;
use App\Enums\OrganizationPermission;
use App\Http\Requests\Members\IndexRequest;
use App\Http\Requests\Members\ShowRequest;
use App\Http\Resources\AllowedDomainResource;
use App\Http\Resources\MemberResource;
use App\Http\Resources\OrganizationPermissionResource;
use App\Http\Resources\PendingInvitationResource;
use App\Http\Resources\RoleOptionResource;
use App\Models\Organization;
use App\Models\OrganizationAllowedDomain;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationUser;
use App\Models\OrganizationUserPermissionOverride;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class MembersController
{
    use AuthorizesRequests;

    public function index(IndexRequest $request): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('viewMembers', $organization);

        /** @var Collection<int, Role> $roles */
        $roles = Role::query()->with('rolePermissions')->get()->keyBy('id');

        /** @var Collection<string, Role> $rolesBySlug */
        $rolesBySlug = $roles->keyBy('slug');

        $actor = auth()->user();

        $membersFilters = $request->membersFilters();
        $pendingFilters = $request->pendingFilters();

        $members = $organization->users()
            ->forOrganizationMembersListing(
                $membersFilters['search'],
                $membersFilters['role'],
                $membersFilters['status'],
                $membersFilters['sort'],
            )
            ->paginate(15, ['*'], 'membersPage')
            ->onEachSide(1)
            ->withQueryString();

        /** @var Collection<int, Collection<int, OrganizationUserPermissionOverride>> $overridesByUserId */
        $overridesByUserId = OrganizationUserPermissionOverride::query()
            ->where('organization_id', $organization->id)
            ->whereIn('user_id', collect($members->items())->pluck('id'))
            ->get()
            ->groupBy('user_id');

        return Inertia::render('members', [
            'members' => $members
                ->through(fn(User $user) => new MemberResource(
                    $user,
                    $roles,
                    $actor,
                    $organization,
                    $overridesByUserId->get($user->id, collect())
                )->resolve()),
            'membersFilters'     => $membersFilters,
            'pendingInvitations' => OrganizationInvitation::query()
                ->forPendingInvitationsListing(
                    $organization,
                    $pendingFilters['search'],
                    $pendingFilters['role'],
                    $pendingFilters['status'],
                    $pendingFilters['sort'],
                )
                ->paginate(15, ['*'], 'pendingPage')
                ->onEachSide(1)
                ->through(fn(OrganizationInvitation $invitation) => new PendingInvitationResource($invitation, $rolesBySlug)->resolve())
                ->withQueryString(),
            'pendingFilters' => $pendingFilters,
            'roles'          => RoleOptionResource::collection($roles->sortBy('slug')->values())->resolve(),
            'invitableRoles' => RoleOptionResource::collection(
                $roles->reject(
                    fn(Role $role) => in_array($role->slug, [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::CUSTOM], true)
                )->sortBy('slug')->values()
            )->resolve(),
            'permissions'    => OrganizationPermissionResource::collection(OrganizationPermission::cases())->resolve(),
            'canCreateRole'  => auth()->user()->can('create', Role::class),
            'allowedDomains' => OrganizationAllowedDomain::query()
                ->forOrganization($organization)
                ->with('creator')
                ->orderBy('domain')
                ->get()
                ->map(fn(OrganizationAllowedDomain $allowedDomain) => new AllowedDomainResource($allowedDomain, $rolesBySlug)->resolve())
                ->all(),
            'selfJoinRoles' => RoleOptionResource::collection(
                $roles
                    ->reject(fn(Role $role) => in_array($role->slug, [
                        DefaultOrganizationRoles::OWNER,
                        DefaultOrganizationRoles::CUSTOM,
                    ], strict: true))
                    ->sortBy('slug')
                    ->values()
            )->resolve(),
            'canManageAllowedDomains' => $actor->can('manageAllowedDomains', $organization),
        ]);
    }

    public function show(
        ShowRequest $request,
        User $user,
        GetMemberDetail $getMemberDetail,
        ListMemberUsbDeviceEvents $listMemberUsbDeviceEvents,
        ListUsbVolumeFiles $listUsbVolumeFiles,
        ListMemberGitRemoteEvents $listMemberGitRemoteEvents,
    ): Response {
        /** @var Organization $organization */
        $organization = tenant();

        $membership = OrganizationUser::query()->forMember($organization, $user)->firstOrFail();

        $this->authorize('viewMemberDetail', [$organization, $membership]);

        $filesEvent = $request->filesEvent();

        return Inertia::render('members/show', [
            ...$getMemberDetail->handle($organization, $user, $membership, auth()->user()),
            'tab'             => $request->tab(),
            'usbDeviceEvents' => Inertia::defer(fn() => $listMemberUsbDeviceEvents->handle($user)),
            'filesSearch'     => $request->filesSearch(),
            'usbVolumeFiles'  => $filesEvent === null
                ? null
                : Inertia::scroll(fn() => $listUsbVolumeFiles->handle($user, $filesEvent, $request->filesSearch()))->matchOn('data.id'),
            'gitRemoteEvents' => Inertia::defer(fn() => $listMemberGitRemoteEvents->handle($user)),
        ]);
    }

    public function deactivate(User $user): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $membership = OrganizationUser::query()->forMember($organization, $user)->firstOrFail();

        $this->authorize('deactivateMember', [$organization, $membership]);

        $membership->deactivate();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Member deactivated.')]);

        return back();
    }

    public function reactivate(User $user): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $membership = OrganizationUser::query()->forMember($organization, $user)->firstOrFail();

        $this->authorize('reactivateMember', [$organization, $membership]);

        $membership->reactivate();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Member reactivated.')]);

        return back();
    }
}
