<?php

declare(strict_types = 1);

namespace App\Models\Traits;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationUserPermissionOverride;
use App\Models\Role;
use Illuminate\Support\Facades\Cache;

trait HandleOrganizationPermissions
{
    use CachesPermissions;

    /** @var array<int, Role|null> */
    private array $organizationRoleCache = [];

    public function organizationRole(Organization $organization): ?Role
    {
        if (array_key_exists($organization->id, $this->organizationRoleCache)) {
            return $this->organizationRoleCache[$organization->id];
        }

        /** @var Organization|null $membership */
        $membership = $this->relationLoaded('organizations')
            ? $this->organizations->firstWhere('id', $organization->id)
            : $this->organizations()->whereKey($organization)->first();

        $roleKey = $membership?->pivot->role;

        if ($roleKey === null) {
            return $this->organizationRoleCache[$organization->id] = null;
        }

        return $this->organizationRoleCache[$organization->id] = $organization->run(
            fn() => Role::with('rolePermissions')->where('slug', $roleKey)->first()
        );
    }

    public function organizationRoleName(Organization $organization, string $roleSlug): string
    {
        if (\array_key_exists($organization->id, $this->organizationRoleCache)) {
            $cachedRole = $this->organizationRoleCache[$organization->id];

            return $cachedRole instanceof Role ? $cachedRole->name : $roleSlug;
        }

        return Cache::remember(
            $this->organizationRoleNameCacheKey($organization, $roleSlug),
            $this->rememberUntil(),
            function () use ($organization, $roleSlug): string {
                $name = $organization->run(
                    fn() => Role::query()->where('slug', $roleSlug)->value('name')
                );

                return is_string($name) ? $name : $roleSlug;
            }
        );
    }

    private function organizationRoleNameCacheKey(Organization $organization, string $roleSlug): string
    {
        return "organization-{$organization->id}::role-{$roleSlug}::name";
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
        $permissions = $this->organizationRole($organization)?->rolePermissions
            ->pluck('permission')
            ->map->value
            ->all() ?? [];

        $overrides = OrganizationUserPermissionOverride::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $this->id)
            ->get();

        foreach ($overrides as $override) {
            $value = $override->permission->value;

            if ($override->granted) {
                if (!in_array($value, $permissions, true)) {
                    $permissions[] = $value;
                }

                continue;
            }

            $permissions = array_values(array_diff($permissions, [$value]));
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
