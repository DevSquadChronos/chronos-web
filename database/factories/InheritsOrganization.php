<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * Resolves organization_id for organization-owned factories: from the parent
 * record when one is given, otherwise from the current tenant, otherwise from
 * a freshly created organization.
 */
trait InheritsOrganization
{
    /**
     * @param  class-string<Model>  $parent
     * @return int|Factory<Organization>
     */
    protected function organizationIdFrom(string $parent, mixed $parentKey): int | Factory
    {
        if ($parentKey instanceof Model) {
            return (int) $parentKey->getAttribute('organization_id');
        }

        if (is_int($parentKey) || (is_string($parentKey) && ctype_digit($parentKey))) {
            return (int) $parent::query()->withoutGlobalScopes()->whereKey($parentKey)->value('organization_id');
        }

        return $this->currentOrganizationId();
    }

    /** @return int|Factory<Organization> */
    protected function currentOrganizationId(): int | Factory
    {
        $tenantKey = tenant()?->getTenantKey();

        return is_numeric($tenantKey) ? (int) $tenantKey : Organization::factory();
    }
}
