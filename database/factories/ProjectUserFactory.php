<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProjectUser> */
class ProjectUserFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => fn(array $attributes) => $this->organizationIdFrom(Project::class, data_get($attributes, 'project_id')),
            'project_id'      => fn(array $attributes) => Project::factory()->state(['organization_id' => $attributes['organization_id']]),
            'user_id'         => User::factory(),
        ];
    }
}
