<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('projects no longer have a settings page', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->get("/{$organization->slug}/projects/{$project->id}/settings")
        ->assertNotFound();

    actingAs($owner)
        ->get(route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]))
        ->assertInertia(fn(Assert $page) => $page->missing('canManageIntegrations'));
});

test('the api token schema is gone', function (): void {
    expect(Schema::hasTable('project_jira_links'))->toBeFalse()
        ->and(Schema::hasColumns('jira_connections', ['email']))->toBeFalse()
        ->and(Schema::hasColumns('jira_connections', ['api_token']))->toBeFalse();
});

test('tasks imported from a jira sprint stay trackable', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    $task = $organization->run(function () use ($member) {
        $project = Project::factory()->create();
        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $task = Task::factory()->create(['project_id' => $project->id, 'jira_issue_id' => '10050', 'jira_issue_key' => 'HSP-42']);
        TimeEntry::factory()->create(['project_id' => $project->id, 'task_id' => $task->id, 'user_id' => $member->id]);

        return $task;
    });

    $this->withHeaders(tokenHeaderFor($member))
        ->getJson("/api/organizations/{$organization->slug}/tasks")
        ->assertOk()
        ->assertJsonPath('tasks.0.id', $task->id);

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson("/api/organizations/{$organization->slug}/tasks/{$task->id}/pin")
        ->assertOk();

    expect($organization->run(fn() => $task->fresh()->jira_issue_key))->toBe('HSP-42');
});
