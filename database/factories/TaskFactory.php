<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\JiraTask;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Task> */
class TaskFactory extends Factory
{
    use InheritsOrganization;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id'      => fn(array $attributes) => $this->organizationIdFrom(Project::class, $attributes['project_id'] ?? null),
            'project_id'           => fn(array $attributes) => Project::factory()->state(['organization_id' => $attributes['organization_id']]),
            'title'                => Str::headline(fake()->slug(3)),
            'description'          => fake()->sentence(),
            'requested_by_user_id' => null,
        ];
    }

    public function adHoc(): static
    {
        return $this->state(fn() => ['is_ad_hoc' => true]);
    }

    public function completed(): static
    {
        return $this->state(fn() => ['completed_at' => now()]);
    }

    public function withEstimate(int $seconds): static
    {
        return $this->state(fn() => ['estimate_seconds' => $seconds]);
    }

    public function withoutDescription(): static
    {
        return $this->state(fn() => ['description' => null]);
    }

    public function requestedBy(User $user): static
    {
        return $this->state(fn() => ['requested_by_user_id' => $user->id]);
    }

    public function fromJira(JiraTask $jiraTask): static
    {
        return $this->state(fn() => [
            'is_from_jira'   => true,
            'jira_task_id'   => $jiraTask->id,
            'jira_issue_id'  => $jiraTask->jira_id,
            'jira_issue_key' => $jiraTask->key,
            'title'          => $jiraTask->name,
            'story_points'   => $jiraTask->estimate_points,
        ]);
    }

    public function retiredFromJira(): static
    {
        return $this->state(fn() => [
            'is_from_jira'   => true,
            'jira_task_id'   => null,
            'jira_issue_id'  => (string) fake()->unique()->numberBetween(100000, 999999),
            'jira_issue_key' => Str::upper(fake()->lexify('???')) . '-' . fake()->unique()->numberBetween(1, 9999),
        ]);
    }
}
