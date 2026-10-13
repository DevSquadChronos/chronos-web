<?php

declare(strict_types = 1);

namespace App\Actions\Members;

use App\Enums\OrganizationPermission;
use App\Http\Resources\MemberDetailResource;
use App\Http\Resources\MemberPermissionResource;
use App\Http\Resources\RoleOptionResource;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

class GetMemberDetail
{
    /** @return array<string, mixed> */
    public function handle(Organization $organization, User $user, OrganizationUser $membership, User $actor): array
    {
        $canEdit = $actor->can('updateMemberRole', [$organization, $membership]);

        $lockedReason = match (true) {
            $membership->hasRole(DefaultOrganizationRoles::OWNER) => 'owner',
            $membership->user_id === $actor->id                   => 'self',
            default                                               => null,
        };

        $role = Role::query()->with('rolePermissions')->whereKey($membership->role_id)->first();

        $assignableRoles = Role::query()
            ->whereNot('slug', DefaultOrganizationRoles::OWNER)
            ->orderBy('slug')
            ->get();

        return [
            'member'       => new MemberDetailResource($user, $membership)->resolve(),
            'canEdit'      => $canEdit,
            'lockedReason' => $lockedReason,
            'roles'        => RoleOptionResource::collection($assignableRoles)->resolve(),
            'permissions'  => collect(OrganizationPermission::cases())
                ->map(fn(OrganizationPermission $permission) => new MemberPermissionResource($permission, $role)->resolve())
                ->values(),
        ];
    }
}
