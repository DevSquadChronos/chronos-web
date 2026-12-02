<?php

declare(strict_types = 1);

namespace App\Actions\Members;

use App\Enums\OrganizationPermission;
use App\Features\ProductManagerReportingLine;
use App\Http\Resources\MemberDetailResource;
use App\Http\Resources\MemberPermissionResource;
use App\Http\Resources\RoleOptionResource;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Collection;
use Laravel\Pennant\Feature;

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
            ->assignable()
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
            'reportingLine' => $this->reportingLine($organization, $user, $membership, $actor),
        ];
    }

    /** @return array<string, mixed> */
    private function reportingLine(Organization $organization, User $user, OrganizationUser $membership, User $actor): array
    {
        $isProductManager = $membership->hasRole(DefaultOrganizationRoles::MANAGER);
        $enabled          = $isProductManager && Feature::for($organization)->active(ProductManagerReportingLine::class);

        if (!$enabled) {
            return ['enabled' => false];
        }

        $managers = $this->managersIn($organization);

        $reportsTo = $membership->reports_to_user_id === null
            ? null
            : $managers->firstWhere('id', $membership->reports_to_user_id);

        $directReportIds = OrganizationUser::query()
            ->where('organization_id', $organization->id)
            ->where('reports_to_user_id', $user->id)
            ->pluck('user_id');

        return [
            'enabled'          => true,
            'isProductManager' => true,
            'canEdit'          => $actor->can('updateMemberReportsTo', [$organization, $membership]),
            'reportsTo'        => $reportsTo === null ? null : ['id' => $reportsTo->id, 'name' => $reportsTo->name],
            'options'          => $managers
                ->reject(fn(User $manager) => $manager->id === $user->id)
                ->map(fn(User $manager) => ['value' => $manager->id, 'label' => $manager->name])
                ->values(),
            'directReports' => $managers
                ->filter(fn(User $manager) => $directReportIds->contains($manager->id))
                ->map(fn(User $manager) => ['id' => $manager->id, 'name' => $manager->name])
                ->values(),
        ];
    }

    /** @return Collection<int, User> */
    private function managersIn(Organization $organization): Collection
    {
        $managerUserIds = OrganizationUser::query()
            ->where('organization_user.organization_id', $organization->id)
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->where('roles.slug', DefaultOrganizationRoles::MANAGER)
            ->pluck('organization_user.user_id');

        return User::query()->whereIn('id', $managerUserIds)->orderBy('name')->get(['id', 'name']);
    }
}
