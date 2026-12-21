<?php

declare(strict_types = 1);

namespace App\Models\Traits;

use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The organizations a user belongs to, owns or has been deactivated in.
 */
trait HandleOrganizationMemberships
{
    /** @return BelongsToMany<Organization, $this, OrganizationUser, 'pivot'> */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class)
            ->using(OrganizationUser::class)
            ->withPivot('role_id', 'deactivated_at')
            ->withTimestamps();
    }

    /**
     * Organizations where this user's membership has not been deactivated.
     *
     * @return BelongsToMany<Organization, $this, OrganizationUser, 'pivot'>
     */
    public function activeOrganizations(): BelongsToMany
    {
        return $this->organizations()->wherePivotNull('deactivated_at');
    }

    /** @return BelongsTo<Organization, $this> */
    public function currentOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function isMemberOf(Organization $organization): bool
    {
        return $this->activeOrganizations()
            ->whereKey($organization)
            ->exists();
    }

    public function isDeactivatedIn(Organization $organization): bool
    {
        return $this->organizations()
            ->wherePivotNotNull('deactivated_at')
            ->whereKey($organization)
            ->exists();
    }

    public function hasDeactivatedMembership(): bool
    {
        return $this->organizations()
            ->wherePivotNotNull('deactivated_at')
            ->exists();
    }

    public function firstActiveOrganization(): ?Organization
    {
        /** @var Organization|null */
        return $this->activeOrganizations()
            ->orderBy('name')
            ->first();
    }

    /**
     * The organizations this user owns. Roles are per organization, so the owner
     * role is matched by slug through the roles table.
     *
     * @return BelongsToMany<Organization, $this, OrganizationUser, 'pivot'>
     */
    public function ownedOrganizations(): BelongsToMany
    {
        return $this->organizations()
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->where('roles.slug', DefaultOrganizationRoles::OWNER);
    }

    /**
     * @return BelongsToMany<Organization, $this, OrganizationUser, 'pivot'>
     */
    public function ownedOrganizationsRequiringTransfer(): BelongsToMany
    {
        return $this->ownedOrganizations()
            ->wherePivotNull('deactivated_at')
            ->whereExists(fn(QueryBuilder $query) => $query
                ->from('organization_user as other_members')
                ->whereColumn('other_members.organization_id', 'organizations.id')
                ->where('other_members.user_id', '!=', $this->id)
                ->whereNull('other_members.deactivated_at'));
    }

    public function isOwnerOf(Organization $organization): bool
    {
        return $this->organizationRoleSlug($organization) === DefaultOrganizationRoles::OWNER;
    }
}
