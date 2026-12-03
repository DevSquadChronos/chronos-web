<?php

declare(strict_types = 1);

use App\Enums\JiraSyncStatus;
use App\Jobs\SyncJiraProjectsJob;
use App\Jobs\SyncProjectJiraTasksJob;
use App\Models\JiraConnection;
use App\Models\JiraTask;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

require_once __DIR__ . '/../../Support/JiraSite.php';

test("an owner of one organization cannot sync a project of another organization's jira", function (bool $useOwnSlug): void {
    Queue::fake();

    $ownerA = User::factory()->withOrganization()->create();

    ['organization' => $organizationB, 'project' => $projectB, 'connection' => $connectionB] = organizationWithLinkedJiraProject();

    $slug = ($useOwnSlug ? $ownerA->currentOrganization : $organizationB)->slug;

    actingAs($ownerA)
        ->post(route('projects.jira.sync', ['organization' => $slug, 'project' => $projectB->id]))
        ->assertNotFound();

    Queue::assertNotPushed(SyncProjectJiraTasksJob::class);
    Queue::assertNotPushed(SyncJiraProjectsJob::class);

    expect($organizationB->run(fn() => $connectionB->refresh()->sync_status))->toBe(JiraSyncStatus::Completed);
})->with([
    'with their own organization in the url' => [true],
    'with the other organization in the url' => [false],
]);

test("a sync of an own project never reaches another organization's connection", function (): void {
    Queue::fake();

    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA, 'connection' => $connectionA] = organizationWithLinkedJiraProject();
    ['organization' => $organizationB, 'connection' => $connectionB]                                             = organizationWithLinkedJiraProject();

    actingAs($ownerA)
        ->post(route('projects.jira.sync', ['organization' => $organizationA->slug, 'project' => $projectA->id]))
        ->assertRedirect();

    expect($organizationA->run(fn() => $connectionA->refresh()->sync_status))->toBe(JiraSyncStatus::Running)
        ->and($organizationB->run(fn() => $connectionB->refresh()->sync_status))->toBe(JiraSyncStatus::Completed);
});

test("the project page lists no Jira task of another organization's linked project", function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA, 'project' => $projectA] = organizationWithLinkedJiraProject();
    ['organization' => $organizationB]                                             = organizationWithLinkedJiraProject();

    $organizationA->run(fn() => JiraTask::factory()->for(JiraConnection::query()->sole()->jiraProjects()->sole())->create(['key' => 'AAA-1']));
    $organizationB->run(fn() => JiraTask::factory()->for(JiraConnection::query()->sole()->jiraProjects()->sole())->create(['key' => 'BBB-1']));

    actingAs($ownerA)
        ->get(route('projects.show', ['organization' => $organizationA->slug, 'project' => $projectA->id]))
        ->assertOk()
        ->assertInertia(fn($page) => $page
            ->where('jira.sprints.0.taskCount', 1)
            ->where('jiraTasks.data', fn($rows) => collect($rows)->pluck('key')->all() === ['AAA-1']));
});
