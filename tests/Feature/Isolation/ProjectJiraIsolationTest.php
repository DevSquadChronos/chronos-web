<?php

declare(strict_types = 1);

use App\Enums\JiraSyncStatus;
use App\Jobs\SyncJiraProjectsJob;
use App\Jobs\SyncProjectJiraTasksJob;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

test("an owner of one organization cannot sync a project of another organization's jira", function (string $slugOf): void {
    Queue::fake();

    $ownerA        = User::factory()->withOrganization()->create();
    $organizationA = $ownerA->currentOrganization;
    $organizationB = User::factory()->withOrganization()->create()->currentOrganization;

    [$projectB, $connectionB] = $organizationB->run(function (): array {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        JiraProject::factory()->for($connection)->linkedTo($project)->create();

        return [$project, $connection];
    });

    $slug = $slugOf === 'own organization' ? $organizationA->slug : $organizationB->slug;

    actingAs($ownerA)
        ->post(route('projects.jira.sync', ['organization' => $slug, 'project' => $projectB->id]))
        ->assertNotFound();

    Queue::assertNotPushed(SyncProjectJiraTasksJob::class);
    Queue::assertNotPushed(SyncJiraProjectsJob::class);

    expect($organizationB->run(fn() => $connectionB->refresh()->sync_status))->toBe(JiraSyncStatus::Completed);
})->with([
    'own organization'   => ['own organization'],
    'other organization' => ['other organization'],
]);

test("a sync of an own project never reaches another organization's connection", function (): void {
    Queue::fake();

    $ownerA        = User::factory()->withOrganization()->create();
    $organizationA = $ownerA->currentOrganization;
    $organizationB = User::factory()->withOrganization()->create()->currentOrganization;

    $connectionB = $organizationB->run(fn() => JiraConnection::factory()->synced()->create());

    [$projectA, $connectionA] = $organizationA->run(function (): array {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        JiraProject::factory()->for($connection)->linkedTo($project)->create();

        return [$project, $connection];
    });

    actingAs($ownerA)
        ->post(route('projects.jira.sync', ['organization' => $organizationA->slug, 'project' => $projectA->id]))
        ->assertRedirect();

    expect($organizationA->run(fn() => $connectionA->refresh()->sync_status))->toBe(JiraSyncStatus::Running)
        ->and($organizationB->run(fn() => $connectionB->refresh()->sync_status))->toBe(JiraSyncStatus::Completed);
});
