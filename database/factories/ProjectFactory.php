<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Project> */
class ProjectFactory extends Factory
{
    use InheritsOrganization;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => fn() => $this->currentOrganizationId(),
            'name'            => Str::headline(fake()->unique()->slug(2)),
            'description'     => fake()->sentence(),
            'archived_at'     => null,
        ];
    }

    public function withoutDescription(): static
    {
        return $this->state(fn() => ['description' => null]);
    }

    public function archived(): static
    {
        return $this->state(fn() => ['archived_at' => now()]);
    }
}
