<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\TaskTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<TaskTemplate> */
class TaskTemplateFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => fn() => $this->currentOrganizationId(),
            'name'            => Str::headline(fake()->unique()->slug(3)),
            'description'     => fake()->sentence(),
        ];
    }

    public function withoutDescription(): static
    {
        return $this->state(fn() => ['description' => null]);
    }
}
