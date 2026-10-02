<?php

declare(strict_types = 1);

use App\Enums\JiraSyncStatus;
use App\Enums\QueuePriority;
use App\Jobs\ImportJiraSprintTasksJob;
use App\Models\JiraConnection;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

function sprintImportUrl(string $organizationSlug, int $projectId): string
{
    return route('projects.jira.sprintImport.store', [
        'organization' => $organizationSlug,
        'project'      => $projectId,
    ]);
}

test('it starts an import and the job completes it synchronously in tests', function () {
    Http::fake([
        '*/rest/agile/1.0/board/*/sprint*' => Http::response(['values' => [['id' => 16815, 'name' => 'Sprint 1']]]),
        '*/rest/agile/1.0/sprint/*/issue*' => Http::response([
            'isLast' => true,
            'issues' => [['id' => '10050', 'key' => 'HSP-42', 'fields' => ['summary' => 'Fix the bug']]],
        ]),
    ]);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);
        $project    = Project::factory()->create();

        ProjectJiraLink::factory()->create([
            'project_id'         => $project->id,
            'jira_connection_id' => $connection->id,
            'jira_board_id'      => '1785',
            'linked_by_user_id'  => $owner->id,
        ]);

        return $project;
    });

    actingAs($owner)
        ->post(sprintImportUrl($organization->slug, $project->id))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($project) {
        expect(ProjectJiraLink::query()->where('project_id', $project->id)->sole()->sync_status)
            ->toBe(JiraSyncStatus::Completed->value);
    });
});

test('it rejects starting an import when no board is selected', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);
        $project    = Project::factory()->create();

        ProjectJiraLink::factory()->create([
            'project_id'         => $project->id,
            'jira_connection_id' => $connection->id,
            'linked_by_user_id'  => $owner->id,
        ]);

        return $project;
    });

    actingAs($owner)
        ->post(sprintImportUrl($organization->slug, $project->id))
        ->assertRedirect()
        ->assertSessionHasErrors('sync');
});

test('it rejects starting a second import while one is already running', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);
        $project    = Project::factory()->create();

        ProjectJiraLink::factory()->create([
            'project_id'         => $project->id,
            'jira_connection_id' => $connection->id,
            'jira_board_id'      => '1785',
            'sync_status'        => JiraSyncStatus::Running->value,
            'linked_by_user_id'  => $owner->id,
        ]);

        return $project;
    });

    actingAs($owner)
        ->post(sprintImportUrl($organization->slug, $project->id))
        ->assertRedirect()
        ->assertSessionHasErrors('sync');
});

test('a user without ManageProjects cannot trigger an import', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role_id' => $organization->roleIdFor(App\Support\DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($viewer)
        ->post(sprintImportUrl($organization->slug, $project->id))
        ->assertForbidden();
});

test('a running sync older than the worker timeout can be retried', function () {
    Http::fake([
        '*/rest/agile/1.0/board/*/sprint*' => Http::response(['values' => [['id' => 16815, 'name' => 'Sprint 1']]]),
        '*/rest/agile/1.0/sprint/*/issue*' => Http::response(['isLast' => true, 'issues' => []]),
    ]);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);
        $project    = Project::factory()->create();

        $link = ProjectJiraLink::factory()->create([
            'project_id'         => $project->id,
            'jira_connection_id' => $connection->id,
            'jira_board_id'      => '1785',
            'sync_status'        => JiraSyncStatus::Running->value,
            'linked_by_user_id'  => $owner->id,
        ]);

        DB::table('project_jira_links')
            ->where('id', $link->id)
            ->update(['updated_at' => now()->subMinutes(20)]);

        return $project;
    });

    actingAs($owner)
        ->post(sprintImportUrl($organization->slug, $project->id))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($project) {
        expect(ProjectJiraLink::query()->where('project_id', $project->id)->sole()->sync_status)
            ->toBe(JiraSyncStatus::Completed->value);
    });
});

test('it pushes the import job onto the long-timeout queue with the expected payload', function () {
    Queue::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);
        $project    = Project::factory()->create();

        ProjectJiraLink::factory()->create([
            'project_id'         => $project->id,
            'jira_connection_id' => $connection->id,
            'jira_board_id'      => '1785',
            'linked_by_user_id'  => $owner->id,
        ]);

        return $project;
    });

    actingAs($owner)
        ->post(sprintImportUrl($organization->slug, $project->id))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    Queue::assertPushed(ImportJiraSprintTasksJob::class, function (ImportJiraSprintTasksJob $job) use ($organization, $project) {
        $reflection = new ReflectionClass($job);

        return $job->queue === QueuePriority::LongTimeout->value
            && $reflection->getProperty('organization')->getValue($job)->is($organization)
            && $reflection->getProperty('projectId')->getValue($job) === $project->id;
    });
});

test('the import job survives a serialize and unserialize round trip', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    $job = new ImportJiraSprintTasksJob($organization, $project->id);

    /** @var ImportJiraSprintTasksJob $revived */
    $revived    = unserialize(serialize($job));
    $reflection = new ReflectionClass($revived);

    expect($revived->queue)->toBe(QueuePriority::LongTimeout->value)
        ->and($reflection->getProperty('organization')->getValue($revived)->is($organization))->toBeTrue()
        ->and($reflection->getProperty('projectId')->getValue($revived))->toBe($project->id);
});
