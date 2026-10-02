<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Role> */
class RoleFactory extends Factory
{
    use InheritsOrganization;

    public function definition(): array
    {
        $name = fake()->unique()->jobTitle();

        return [
            'organization_id' => fn() => $this->currentOrganizationId(),
            'name'            => $name,
            'slug'            => Str::slug($name),
        ];
    }
}
