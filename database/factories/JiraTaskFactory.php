<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\JiraProject;
use App\Models\JiraTask;
use Carbon\CarbonInterface;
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

    public function completed(?CarbonInterface $at = null): static
    {
        return $this->state(fn() => ['completed_at' => $at ?? now()]);
    }

    public function inSprint(string $id, string $name, CarbonInterface $startedAt): static
    {
        return $this->state(fn() => ['sprint_jira_id' => $id, 'sprint_name' => $name, 'sprint_started_at' => $startedAt]);
    }

    public function inEpic(string $key, string $name): static
    {
        return $this->state(fn() => ['epic_key' => $key, 'epic_name' => $name]);
    }
}
