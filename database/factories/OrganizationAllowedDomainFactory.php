<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\Organization;
use App\Models\OrganizationAllowedDomain;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<OrganizationAllowedDomain>
 */
class OrganizationAllowedDomainFactory extends Factory
{
    protected $model = OrganizationAllowedDomain::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'domain'          => Str::lower(fake()->unique()->domainName()),
            'default_role'    => DefaultOrganizationRoles::MEMBER,
            'created_by'      => null,
        ];
    }
}
