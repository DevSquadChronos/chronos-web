<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\JiraProject;
use App\Models\JiraTask;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<JiraTask> */
class JiraTaskFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => fn(array $attributes) => $this->organizationIdFrom(JiraProject::class, $attributes['jira_project_id'] ?? null),
            'jira_project_id' => fn(array $attributes) => JiraProject::factory()->state(['organization_id' => $attributes['organization_id']]),
            'jira_id'         => (string) fake()->unique()->numberBetween(100000, 999999),
            'key'             => Str::upper(fake()->lexify('???')) . '-' . fake()->unique()->numberBetween(1, 9999),
            'name'            => fake()->sentence(),
            'estimate_points' => null,
        ];
    }

    public function estimated(float $points): static
    {
        return $this->state(fn() => ['estimate_points' => $points]);
    }
}
