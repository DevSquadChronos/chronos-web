<?php

declare(strict_types = 1);

namespace App\Models\Traits;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Role;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Cache;
use Stancl\Tenancy\Database\ParentModelScope;

trait HandleOrganizationPermissions
{
    use CachesPermissions;

    /** @var array<int, Role|null> */
    private array $organizationRoleCache = [];

    /** @var array<int, string|null> */
    private array $organizationRoleSlugCache = [];

    public function organizationRoleSlug(Organization $organization): ?string
    {
        if (array_key_exists($organization->id, $this->organizationRoleSlugCache)) {
            return $this->organizationRoleSlugCache[$organization->id];
        }

        $slug = OrganizationUser::query()
            ->where('organization_user.organization_id', $organization->id)
            ->where('organization_user.user_id', $this->id)
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->value('roles.slug');

        return $this->organizationRoleSlugCache[$organization->id] = is_string($slug) ? $slug : null;
    }

    public function organizationRole(Organization $organization): ?Role
    {
        if (array_key_exists($organization->id, $this->organizationRoleCache)) {
            return $this->organizationRoleCache[$organization->id];
        }

        /** @var Organization|null $membership */
        $membership = $this->relationLoaded('organizations')
            ? $this->organizations->firstWhere('id', $organization->id)
            : $this->organizations()->whereKey($organization)->first();

        $roleId = $membership?->pivot->role_id;

        if ($roleId === null) {
            return $this->organizationRoleCache[$organization->id] = null;
        }

        return $this->organizationRoleCache[$organization->id] = $organization->roles()
            ->with(['rolePermissions' => fn(Relation $query) => $query->withoutGlobalScope(ParentModelScope::class)])
            ->whereKey($roleId)
            ->first();
    }

    public function organizationRoleName(Organization $organization, int $roleId): string
    {
        if (\array_key_exists($organization->id, $this->organizationRoleCache)) {
            $cachedRole = $this->organizationRoleCache[$organization->id];

            return $cachedRole instanceof Role ? $cachedRole->name : '';
        }

        return Cache::remember(
            $this->organizationRoleNameCacheKey($organization, $roleId),
            $this->rememberUntil(),
            function () use ($organization, $roleId): string {
                $name = $organization->roles()->whereKey($roleId)->value('name');

                return is_string($name) ? $name : '';
            }
        );
    }

    private function organizationRoleNameCacheKey(Organization $organization, int $roleId): string
    {
        return "organization-{$organization->id}::role-{$roleId}::name";
    }

    public function hasOrganizationPermission(Organization $organization, OrganizationPermission $permission): bool
    {
        /** @var array<string> $permissions */
        $permissions = app()->runningUnitTests()
            ? $this->resolveOrganizationPermissions($organization)
            : Cache::remember(
                $this->organizationPermissionsCacheKey($organization),
                $this->rememberUntil(),
                fn() => $this->resolveOrganizationPermissions($organization)
            );

        return in_array($permission->value, $permissions, true);
    }

    /** @return array<int, string> */
    private function resolveOrganizationPermissions(Organization $organization): array
    {
        $role = $this->organizationRole($organization);

        $permissions = $role?->rolePermissions
            ->pluck('permission')
            ->map->value
            ->all() ?? [];

        if (!$role instanceof Role) {
            return $permissions;
        }

        if (in_array(OrganizationPermission::ViewAdminDashboard->value, $permissions, true)) {
            return array_values(array_diff($permissions, [
                OrganizationPermission::ViewTeamDashboard->value,
                OrganizationPermission::ViewUserDashboard->value,
            ]));
        }

        if (!in_array(OrganizationPermission::ViewUserDashboard->value, $permissions, true)) {
            $permissions[] = OrganizationPermission::ViewUserDashboard->value;
        }

        return $permissions;
    }

    private function organizationPermissionsCacheKey(Organization $organization): string
    {
        return "user::{$this->id}::organization-{$organization->id}::permissions";
    }

    public function refreshOrganizationPermissions(Organization $organization): void
    {
        unset($this->organizationRoleCache[$organization->id], $this->organizationRoleSlugCache[$organization->id]);

        if (app()->runningUnitTests()) {
            return;
        }

        Cache::forget($this->organizationPermissionsCacheKey($organization));
    }
}
