<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\Project;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<JiraProject> */
class JiraProjectFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id'    => fn(array $attributes) => $this->organizationIdFrom(JiraConnection::class, $attributes['jira_connection_id'] ?? null),
            'jira_connection_id' => fn(array $attributes) => JiraConnection::factory()->state(['organization_id' => $attributes['organization_id']]),
            'jira_id'            => (string) fake()->unique()->numberBetween(10000, 99999),
            'key'                => Str::upper(fake()->unique()->lexify('???')),
            'name'               => Str::headline(fake()->unique()->slug(2)),
            'is_new'             => false,
        ];
    }

    public function newlySynced(): static
    {
        return $this->state(fn() => ['is_new' => true]);
    }

    public function syncedAt(CarbonInterface $at): static
    {
        return $this->state(fn() => ['last_synced_at' => $at]);
    }

    public function linkedTo(Project $project): static
    {
        return $this->state(fn() => ['project_id' => $project->id]);
    }
}
