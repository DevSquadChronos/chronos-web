<?php

declare(strict_types = 1);

use App\Actions\Jira\SyncProjectJiraTasks;
use App\Enums\JiraSyncStatus;
use App\Enums\QueuePriority;
use App\Jobs\SyncJiraProjectsJob;
use App\Jobs\SyncProjectJiraTasksJob;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

/**
 * @return array{owner: User, organization: Organization, project: Project, connection: JiraConnection}
 */
function organizationWithLinkedJiraProject(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$project, $connection] = $organization->run(function (): array {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        JiraProject::factory()->for($connection)->linkedTo($project)->create();

        return [$project, $connection];
    });

    return ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'connection' => $connection];
}

function projectJiraSyncUrl(Organization $organization, Project $project): string
{
    return route('projects.jira.sync', ['organization' => $organization->slug, 'project' => $project->id]);
}

test('a user with ManageProjects starts a project sync', function (string $role): void {
    Queue::fake();

    ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'connection' => $connection] = organizationWithLinkedJiraProject();
    $actor                                                                                                   = $role === DefaultOrganizationRoles::OWNER ? $owner : activeMemberOf($organization, $role);

    actingAs($actor)
        ->post(projectJiraSyncUrl($organization, $project))
        ->assertRedirect();

    $organization->run(fn() => expect($connection->refresh()->sync_status)->toBe(JiraSyncStatus::Running));

    Queue::assertPushed(SyncProjectJiraTasksJob::class, 1);
    Queue::assertPushed(SyncProjectJiraTasksJob::class, fn(SyncProjectJiraTasksJob $job) => $job->jiraConnectionId === $connection->id && $job->projectId === $project->id);
    Queue::assertNotPushed(SyncJiraProjectsJob::class);
})->with([DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN]);

test('a user without ManageProjects cannot start a project sync', function (string $role): void {
    Queue::fake();

    ['organization' => $organization, 'project' => $project, 'connection' => $connection] = organizationWithLinkedJiraProject();

    actingAs(activeMemberOf($organization, $role))
        ->post(projectJiraSyncUrl($organization, $project))
        ->assertForbidden();

    Queue::assertNotPushed(SyncProjectJiraTasksJob::class);
    Queue::assertNotPushed(SyncJiraProjectsJob::class);
    $organization->run(fn() => expect($connection->refresh()->sync_status)->toBe(JiraSyncStatus::Completed));
})->with([DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER]);

test('an archived project cannot be synced', function (): void {
    Queue::fake();

    ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'connection' => $connection] = organizationWithLinkedJiraProject();

    $organization->run(fn() => Project::query()->whereKey($project->id)->update(['archived_at' => now()]));

    actingAs($owner)
        ->post(projectJiraSyncUrl($organization, $project))
        ->assertForbidden();

    Queue::assertNotPushed(SyncProjectJiraTasksJob::class);
    Queue::assertNotPushed(SyncJiraProjectsJob::class);
    $organization->run(fn() => expect($connection->refresh()->sync_status)->toBe(JiraSyncStatus::Completed));
});

test('without a jira connection nothing is dispatched and an error toast is flashed', function (): void {
    Queue::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(projectJiraSyncUrl($organization, $project))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Jira is not connected.']);

    Queue::assertNotPushed(SyncProjectJiraTasksJob::class);
    Queue::assertNotPushed(SyncJiraProjectsJob::class);
});

test('a project that is not linked to a jira project is not synced', function (): void {
    Queue::fake();

    ['owner' => $owner, 'organization' => $organization, 'connection' => $connection] = organizationWithLinkedJiraProject();

    $unlinkedProject = $organization->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->post(projectJiraSyncUrl($organization, $unlinkedProject))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'This project is not linked to a Jira project.']);

    Queue::assertNotPushed(SyncProjectJiraTasksJob::class);
    Queue::assertNotPushed(SyncJiraProjectsJob::class);
    $organization->run(fn() => expect($connection->refresh()->sync_status)->toBe(JiraSyncStatus::Completed));
});

test('a running sync is not started twice unless it went stale', function (int $minutesAgo, int $pushed): void {
    Queue::fake();

    ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'connection' => $connection] = organizationWithLinkedJiraProject();

    $organization->run(function () use ($connection, $minutesAgo): void {
        $connection->timestamps = false;
        $connection->forceFill(['sync_status' => JiraSyncStatus::Running, 'updated_at' => now()->subMinutes($minutesAgo)])->save();
    });

    actingAs($owner)
        ->post(projectJiraSyncUrl($organization, $project))
        ->assertRedirect();

    Queue::assertPushed(SyncProjectJiraTasksJob::class, $pushed);
})->with([
    'running'      => [1, 0],
    'stale (11 m)' => [11, 1],
]);

test('a running full sync blocks a project sync', function (): void {
    Queue::fake();

    ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'connection' => $connection] = organizationWithLinkedJiraProject();

    $organization->run(fn() => JiraConnection::query()->whereKey($connection->id)->update(['sync_status' => JiraSyncStatus::Running->value, 'updated_at' => now()]));

    actingAs($owner)
        ->post(projectJiraSyncUrl($organization, $project))
        ->assertRedirect();

    Queue::assertNotPushed(SyncProjectJiraTasksJob::class);
    Queue::assertNotPushed(SyncJiraProjectsJob::class);
});

test('the project sync is throttled to ten requests a minute', function (): void {
    Queue::fake();

    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = organizationWithLinkedJiraProject();

    foreach (range(1, 10) as $attempt) {
        actingAs($owner)->post(projectJiraSyncUrl($organization, $project))->assertRedirect();
    }

    actingAs($owner)
        ->post(projectJiraSyncUrl($organization, $project))
        ->assertStatus(429);
});

test('the job runs on the long timeout queue with its own retry window', function (): void {
    Queue::fake();

    $organization = Organization::factory()->create();

    SyncProjectJiraTasksJob::dispatch($organization, 1, 2);

    Queue::assertPushedOn(QueuePriority::LongTimeout->value, SyncProjectJiraTasksJob::class, fn(SyncProjectJiraTasksJob $job) => $job->connection === 'redis-long-timeout' && $job->timeout === 300);
});

test('the job syncs its project', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function () use ($organization): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->syncing()->create();

        $sync = Mockery::mock(SyncProjectJiraTasks::class);
        $sync->expects('handle')->withArgs(fn(JiraConnection $synced, Project $syncedProject) => $synced->is($connection) && $syncedProject->is($project));

        new SyncProjectJiraTasksJob($organization, $connection->id, $project->id)->handle($sync);
    });
});

test('the job does nothing once its connection or project is gone', function (bool $connectionExists, bool $projectExists): void {
    $organization = Organization::factory()->create();

    $organization->run(function () use ($organization, $connectionExists, $projectExists): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->syncing()->create();

        $sync = Mockery::mock(SyncProjectJiraTasks::class);
        $sync->expects('handle')->never();

        new SyncProjectJiraTasksJob($organization, $connectionExists ? $connection->id : 999, $projectExists ? $project->id : 999)->handle($sync);
    });
})->with([
    'connection gone' => [false, true],
    'project gone'    => [true, false],
]);

test('a job that fails marks the sync failed outside tenancy', function (): void {
    $organization = Organization::factory()->create();
    $connection   = $organization->run(fn() => JiraConnection::factory()->syncing()->create());

    expect(tenant())->toBeNull();

    new SyncProjectJiraTasksJob($organization, $connection->id, 1)->failed(new RuntimeException('boom'));

    $organization->run(function () use ($connection): void {
        $connection->refresh();

        expect($connection->sync_status)->toBe(JiraSyncStatus::Failed)
            ->and($connection->last_sync_error)->toBe('The sync failed unexpectedly. Please try again.');
    });
});
