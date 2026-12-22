<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\OrganizationPermission;
use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Role> */
class RoleFactory extends Factory
{
    use InheritsOrganization;

    public function definition(): array
    {
        return [
            'organization_id' => fn() => $this->currentOrganizationId(),
            'name'            => fake()->unique()->jobTitle(),
            'slug'            => fn(array $attributes) => Str::slug($attributes['name']) . '-' . Str::lower(Str::random(4)),
        ];
    }

    public function withPermissions(OrganizationPermission ...$permissions): static
    {
        return $this->afterCreating(function (Role $role) use ($permissions): void {
            foreach ($permissions as $permission) {
                $role->rolePermissions()->create(['permission' => $permission->value]);
            }
        });
    }
}
