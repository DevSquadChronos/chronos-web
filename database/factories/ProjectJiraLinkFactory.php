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
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $key = Str::upper(fake()->unique()->lexify('???'));

        return [
            'project_id'         => Project::factory(),
            'jira_connection_id' => JiraConnection::factory(),
            'jira_project_id'    => (string) fake()->unique()->numberBetween(10000, 99999),
            'jira_project_key'   => $key,
            'jira_project_name'  => Str::headline(fake()->unique()->slug(2)),
            'linked_by_user_id'  => 1,
            'sync_status'        => 'idle',
        ];
    }
}
