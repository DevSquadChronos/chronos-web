<?php

declare(strict_types = 1);

use App\Enums\JiraSyncStatus;
use App\Jobs\ImportJiraSprintTasksJob;
use App\Models\JiraConnection;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Http;

test('it imports the active sprint and marks the link completed', function () {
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
            'sync_status'        => JiraSyncStatus::Running->value,
            'linked_by_user_id'  => $owner->id,
        ]);

        return $project;
    });

    $organization->run(function () use ($organization, $project) {
        ImportJiraSprintTasksJob::dispatch($organization, $project->id);
    });

    $organization->run(function () use ($project) {
        $link = ProjectJiraLink::query()->where('project_id', $project->id)->sole();

        expect($link->sync_status)->toBe(JiraSyncStatus::Completed->value)
            ->and($link->last_sync_summary)->toEqual(['imported' => 1, 'skipped' => 0])
            ->and($link->last_sync_error)->toBeNull()
            ->and(Task::query()->where('project_id', $project->id)->count())->toBe(1);
    });
});

test('it marks the link failed when there is no active sprint', function () {
    Http::fake(['*/rest/agile/1.0/board/*/sprint*' => Http::response(['values' => []])]);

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

    $organization->run(function () use ($organization, $project) {
        ImportJiraSprintTasksJob::dispatch($organization, $project->id);
    });

    $organization->run(function () use ($project) {
        $link = ProjectJiraLink::query()->where('project_id', $project->id)->sole();

        expect($link->sync_status)->toBe(JiraSyncStatus::Failed->value)
            ->and($link->last_sync_error)->toBe('No active sprint was found on the selected board.');
    });
});

test('it bails out safely when the project jira link no longer exists', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    $job = new ImportJiraSprintTasksJob($organization, $project->id);

    $organization->run(fn() => $job->handle(
        app(App\Actions\Jira\FindActiveSprint::class),
        app(App\Actions\Jira\FetchSprintIssues::class),
        app(App\Actions\Jira\ImportSprintTasks::class),
        app(App\Actions\Jira\ResolveStoryPointsField::class),
    ));

    $organization->run(function () use ($project) {
        expect(ProjectJiraLink::query()->where('project_id', $project->id)->exists())->toBeFalse()
            ->and(Task::query()->where('project_id', $project->id)->count())->toBe(0);
    });
});

test('an unexpected throwable marks the link failed with a generic message and re-throws', function () {
    Http::fake([
        '*/rest/agile/1.0/board/*/sprint*' => Http::response(['values' => [['id' => 16815, 'name' => 'Sprint 1']]]),
        '*/rest/agile/1.0/sprint/*/issue*' => Http::response(['isLast' => true, 'issues' => []]),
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
            'sync_status'        => JiraSyncStatus::Running->value,
            'linked_by_user_id'  => $owner->id,
        ]);

        return $project;
    });

    $importSprintTasks = Mockery::mock(App\Actions\Jira\ImportSprintTasks::class);
    $importSprintTasks->shouldReceive('handle')->andThrow(new RuntimeException('database exploded'));

    $job = new ImportJiraSprintTasksJob($organization, $project->id);

    expect(fn() => $organization->run(fn() => $job->handle(
        app(App\Actions\Jira\FindActiveSprint::class),
        app(App\Actions\Jira\FetchSprintIssues::class),
        $importSprintTasks,
        app(App\Actions\Jira\ResolveStoryPointsField::class),
    )))->toThrow(RuntimeException::class, 'database exploded');

    $organization->run(function () use ($project) {
        $link = ProjectJiraLink::query()->where('project_id', $project->id)->sole();

        expect($link->sync_status)->toBe(JiraSyncStatus::Failed->value)
            ->and($link->last_sync_error)->toBe('The sync failed unexpectedly. Please try again.')
            ->and($link->last_synced_at)->not->toBeNull();
    });
});

test('the failed hook marks a link failed even when handle never recorded an outcome', function () {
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

    new ImportJiraSprintTasksJob($organization, $project->id)->failed(new RuntimeException('worker timed out'));

    $organization->run(function () use ($project) {
        $link = ProjectJiraLink::query()->where('project_id', $project->id)->sole();

        expect($link->sync_status)->toBe(JiraSyncStatus::Failed->value)
            ->and($link->last_sync_error)->toBe('The sync failed unexpectedly. Please try again.');
    });
});

test('the failed hook is a no-op when the link no longer exists', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(fn() => Project::factory()->create());

    new ImportJiraSprintTasksJob($organization, $project->id)->failed(new RuntimeException('worker timed out'));

    $organization->run(function () use ($project) {
        expect(ProjectJiraLink::query()->where('project_id', $project->id)->exists())->toBeFalse();
    });
});

test('a sprint import dispatched from one organization only reads and writes that organization', function () {
    Http::fake([
        '*/rest/agile/1.0/board/*/sprint*' => Http::response(['values' => [['id' => 16815, 'name' => 'Sprint 1']]]),
        '*/rest/agile/1.0/sprint/*/issue*' => Http::response([
            'isLast' => true,
            'issues' => [['id' => '10050', 'key' => 'HSP-42', 'fields' => ['summary' => 'Fix the bug']]],
        ]),
    ]);

    $owner      = User::factory()->withOrganization()->create();
    $a          = $owner->currentOrganization;
    $otherOwner = User::factory()->withOrganization()->create();
    $b          = $otherOwner->currentOrganization;

    $linkedProject = function (User $linkedBy) {
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $linkedBy->id]);
        $project    = Project::factory()->create();

        ProjectJiraLink::factory()->create([
            'project_id'         => $project->id,
            'jira_connection_id' => $connection->id,
            'jira_board_id'      => '1785',
            'sync_status'        => JiraSyncStatus::Running->value,
            'linked_by_user_id'  => $linkedBy->id,
        ]);

        return $project;
    };

    $project = $a->run(fn() => $linkedProject($owner));
    $b->run(fn() => $linkedProject($otherOwner));

    $a->run(function () use ($a, $project) {
        ImportJiraSprintTasksJob::dispatch($a, $project->id);
    });

    expect(tenancy()->initialized)->toBeFalse()
        ->and($a->run(fn() => Task::query()->count()))->toBe(1)
        ->and($b->run(fn() => Task::query()->count()))->toBe(0)
        ->and($b->run(fn() => ProjectJiraLink::query()->sole()->sync_status))->toBe(JiraSyncStatus::Running->value);
});
