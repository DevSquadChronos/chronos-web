<?php

declare(strict_types = 1);

use App\Actions\Jira\SyncJiraProjects;
use App\Enums\JiraSyncStatus;
use App\Jobs\SyncJiraProjectsJob;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('owners and workspace admins start a sync', function (string $role): void {
    Queue::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $actor        = $role === DefaultOrganizationRoles::OWNER ? $owner : activeMemberOf($organization, $role);

    $connection = $organization->run(fn() => JiraConnection::factory()->synced()->create());

    actingAs($actor)
        ->post(route('integrations.jira.sync', ['organization' => $organization->slug]))
        ->assertRedirect(route('integrations.jira.show', ['organization' => $organization->slug]));

    expect($organization->run(fn() => $connection->refresh()->sync_status))->toBe(JiraSyncStatus::Running);
    Queue::assertPushed(SyncJiraProjectsJob::class, 1);
})->with([DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN]);

test('a running sync is not started twice unless it went stale', function (int $minutesAgo, int $pushed): void {
    Queue::fake();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () use ($minutesAgo): void {
        $connection             = JiraConnection::factory()->syncing()->create();
        $connection->timestamps = false;
        $connection->forceFill(['updated_at' => now()->subMinutes($minutesAgo)])->save();
    });

    actingAs($owner)
        ->post(route('integrations.jira.sync', ['organization' => $organization->slug]))
        ->assertRedirect(route('integrations.jira.show', ['organization' => $organization->slug]));

    Queue::assertPushed(SyncJiraProjectsJob::class, $pushed);
})->with([
    'running'      => [1, 0],
    'stale (11 m)' => [11, 1],
]);

test('sync now needs a connection', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->post(route('integrations.jira.sync', ['organization' => $owner->currentOrganization->slug]))
        ->assertNotFound();
});

test('managers cannot sync or disconnect', function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;
    $organization->run(fn() => JiraConnection::factory()->create());
    $manager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    actingAs($manager)
        ->post(route('integrations.jira.sync', ['organization' => $organization->slug]))
        ->assertForbidden();

    actingAs($manager)
        ->delete(route('integrations.jira.destroy', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('disconnect removes the connection and its synced copy only', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $other        = User::factory()->withOrganization()->create()->currentOrganization;

    [$task, $timeEntry] = $organization->run(function () {
        $project = JiraProject::factory()->create();
        JiraTask::factory()->for($project)->create(['jira_id' => '20001']);
        $task = Task::factory()->create(['jira_issue_id' => '20001', 'jira_issue_key' => 'WEB-1']);

        return [$task, TimeEntry::factory()->create(['task_id' => $task->id, 'project_id' => $task->project_id])];
    });

    $other->run(fn() => JiraTask::factory()->create());

    actingAs($owner)
        ->delete(route('integrations.jira.destroy', ['organization' => $organization->slug]))
        ->assertRedirect(route('integrations.jira.show', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Jira disconnected']);

    $organization->run(function () use ($task, $timeEntry): void {
        expect(JiraConnection::query()->exists())->toBeFalse()
            ->and(JiraProject::query()->exists())->toBeFalse()
            ->and(JiraTask::query()->exists())->toBeFalse()
            ->and($task->fresh())->not->toBeNull()
            ->and($timeEntry->fresh())->not->toBeNull();
    });

    $other->run(fn() => expect(JiraConnection::query()->count())->toBe(1)
        ->and(JiraTask::query()->count())->toBe(1));

    actingAs($owner)
        ->get(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('jiraConnected', false));
});

test('disconnect retires every live jira task and keeps their time entries', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$task, $timeEntry] = $organization->run(function () {
        $project  = Project::factory()->create();
        $jiraTask = JiraTask::factory()->for(JiraProject::factory()->linkedTo($project))->create();
        $task     = Task::factory()->fromJira($jiraTask)->create(['project_id' => $project->id]);

        return [$task, TimeEntry::factory()->forTask($task)->create()];
    });

    actingAs($owner)
        ->delete(route('integrations.jira.destroy', ['organization' => $organization->slug]))
        ->assertRedirect();

    $organization->run(function () use ($task, $timeEntry): void {
        expect($task->refresh()->jira_task_id)->toBeNull()
            ->and($task->is_from_jira)->toBeTrue()
            ->and($timeEntry->refresh()->task_id)->toBe($task->id);
    });
});

test('disconnect needs a connection', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->delete(route('integrations.jira.destroy', ['organization' => $owner->currentOrganization->slug]))
        ->assertNotFound();
});

test('a sync handled after disconnect writes nothing', function (): void {
    Http::preventStrayRequests();
    Http::fake();

    $organization = User::factory()->withOrganization()->create()->currentOrganization;
    $connection   = $organization->run(fn() => JiraConnection::factory()->syncing()->create());

    $organization->run(function () use ($organization, $connection): void {
        $connection->delete();

        new SyncJiraProjectsJob($organization, $connection->id)->handle(app(SyncJiraProjects::class));

        expect(JiraConnection::query()->exists())->toBeFalse()
            ->and(JiraProject::query()->exists())->toBeFalse();
    });

    Http::assertNothingSent();
});
