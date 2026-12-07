<?php

declare(strict_types = 1);

namespace App\Models\Traits;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Cache;
use Stancl\Tenancy\Database\ParentModelScope;

trait HandleOrganizationPermissions
{
    use CachesPermissions;

    /** @var array<int, Role|null> */
    private array $organizationRoleCache = [];

    public function organizationRoleSlug(Organization $organization): ?string
    {
        return $this->organizationRole($organization)?->slug;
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

    /**
     * Whether this user may hand the given role to someone else. Holders of ManageRoles may assign any
     * role but Owner, since they can already edit those roles; everyone else may only assign a role
     * whose permissions they already hold, so nobody grants more than they have.
     */
    public function canAssignRole(Organization $organization, Role $role): bool
    {
        if ($role->slug === DefaultOrganizationRoles::OWNER) {
            return false;
        }

        if ($this->hasOrganizationPermission($organization, OrganizationPermission::ManageRoles)) {
            return true;
        }

        $held   = self::comparablePermissions($this->organizationRole($organization)?->permissionKeys() ?? []);
        $target = self::comparablePermissions($role->permissionKeys());

        return array_diff($target, $held) === [];
    }

    /**
     * Whether this user sits above a member holding the given role. Holders of ManageRoles sit above every
     * role but Owner; everyone else only above a role whose permissions are a strict subset of their own,
     * so peers and anyone with a broader role are out of reach.
     */
    public function outranksRole(Organization $organization, ?Role $role): bool
    {
        if (!$role instanceof Role || !$this->canAssignRole($organization, $role)) {
            return false;
        }

        return $this->hasOrganizationPermission($organization, OrganizationPermission::ManageRoles)
            || array_diff(
                self::comparablePermissions($this->organizationRole($organization)?->permissionKeys() ?? []),
                self::comparablePermissions($role->permissionKeys()),
            ) !== [];
    }

    /**
     * Normalizes a role's permission keys so two roles compare fairly: every role sees its own dashboard,
     * and the admin dashboard already covers the team dashboard.
     *
     * @param  array<int, string>  $keys
     * @return array<int, string>
     */
    private static function comparablePermissions(array $keys): array
    {
        $keys[] = OrganizationPermission::ViewUserDashboard->value;

        if (in_array(OrganizationPermission::ViewAdminDashboard->value, $keys, true)) {
            $keys[] = OrganizationPermission::ViewTeamDashboard->value;
        }

        return array_values(array_unique($keys));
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
        unset($this->organizationRoleCache[$organization->id]);

        if (app()->runningUnitTests()) {
            return;
        }

        Cache::forget($this->organizationPermissionsCacheKey($organization));
    }
}
