<?php

declare(strict_types = 1);

namespace App\Support\Tenancy;

use App\Models\Organization;
use Illuminate\Routing\Route;
use Stancl\Tenancy\Contracts\Tenant;
use Stancl\Tenancy\Exceptions\TenantCouldNotBeIdentifiedByPathException;
use Stancl\Tenancy\Resolvers\PathTenantResolver;

/**
 * Identifies the organization by the slug in the URL path, while the tenant
 * key (and every organization_id column) stays the numeric id.
 */
class OrganizationSlugPathResolver extends PathTenantResolver
{
    /** @param mixed ...$args */
    #[\Override]
    public function resolveWithoutCache(...$args): Tenant
    {
        /** @var Route $route */
        $route = $args[0];

        $slug = $route->parameter(static::$tenantParameterName);

        if (is_string($slug)) {
            $route->forgetParameter(static::$tenantParameterName);

            if ($organization = Organization::query()->where('slug', $slug)->first()) {
                return $organization;
            }
        }

        throw new TenantCouldNotBeIdentifiedByPathException($slug);
    }
}
