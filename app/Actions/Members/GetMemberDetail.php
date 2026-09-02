<?php

declare(strict_types = 1);

namespace App\Actions\Members;

use App\Enums\OrganizationPermission;
use App\Http\Resources\MemberDetailResource;
use App\Http\Resources\MemberPermissionResource;
use App\Http\Resources\RoleOptionResource;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\OrganizationUserPermissionOverride;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Collection;

class GetMemberDetail
{
    /** @return array<string, mixed> */
    public function handle(Organization $organization, User $user, OrganizationUser $membership, User $actor): array
    {
        $canEdit = $actor->can('updateMemberRole', [$organization, $membership]);

        $lockedReason = match (true) {
            $membership->role === DefaultOrganizationRoles::OWNER => 'owner',
            $membership->user_id === $actor->id                   => 'self',
            default                                               => null,
        };

        $role = $organization->run(fn() => Role::query()->with('rolePermissions')->where('slug', $membership->role)->first());

        $assignableRoles = $organization->run(
            fn() => Role::query()
                ->whereNotIn('slug', [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::CUSTOM])
                ->orderBy('slug')
                ->get()
        );

        /** @var Collection<string, OrganizationUserPermissionOverride> $overrides */
        $overrides = OrganizationUserPermissionOverride::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->get()
            ->keyBy(fn(OrganizationUserPermissionOverride $override) => $override->permission->value);

        return [
            'member'       => new MemberDetailResource($user, $membership)->resolve(),
            'canEdit'      => $canEdit,
            'lockedReason' => $lockedReason,
            'roles'        => RoleOptionResource::collection($assignableRoles)->resolve(),
            'permissions'  => collect(OrganizationPermission::cases())
                ->map(fn(OrganizationPermission $permission) => new MemberPermissionResource($permission, $role, $overrides)->resolve())
                ->values(),
        ];
    }
}
