<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\JiraConnection;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ProjectJiraLink> */
class ProjectJiraLinkFactory extends Factory
{
    use InheritsOrganization;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $key = Str::upper(fake()->unique()->lexify('???'));

        return [
            'organization_id'    => fn(array $attributes) => $this->organizationIdFrom(Project::class, $attributes['project_id'] ?? null),
            'project_id'         => fn(array $attributes) => Project::factory()->state(['organization_id' => $attributes['organization_id']]),
            'jira_connection_id' => fn(array $attributes) => JiraConnection::factory()->state(['organization_id' => $attributes['organization_id']]),
            'jira_project_id'    => (string) fake()->unique()->numberBetween(10000, 99999),
            'jira_project_key'   => $key,
            'jira_project_name'  => Str::headline(fake()->unique()->slug(2)),
            'linked_by_user_id'  => 1,
        ];
    }
}
