<?php

declare(strict_types = 1);

namespace App\Models\Traits;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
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
        return $this->organizationRole($organization)?->rolePermissions
            ->pluck('permission')
            ->map->value
            ->all() ?? [];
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
