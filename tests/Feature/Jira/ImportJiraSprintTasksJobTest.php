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

    new ImportJiraSprintTasksJob($organization, $project->id)->handle(
        app(App\Actions\Jira\FindActiveSprint::class),
        app(App\Actions\Jira\FetchSprintIssues::class),
        app(App\Actions\Jira\ImportSprintTasks::class),
    );

    $organization->run(function () use ($project) {
        $link = ProjectJiraLink::query()->where('project_id', $project->id)->sole();

        expect($link->sync_status)->toBe(JiraSyncStatus::Completed->value)
            ->and($link->last_sync_summary)->toBe(['imported' => 1, 'skipped' => 0])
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

    new ImportJiraSprintTasksJob($organization, $project->id)->handle(
        app(App\Actions\Jira\FindActiveSprint::class),
        app(App\Actions\Jira\FetchSprintIssues::class),
        app(App\Actions\Jira\ImportSprintTasks::class),
    );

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

    $job->handle(
        app(App\Actions\Jira\FindActiveSprint::class),
        app(App\Actions\Jira\FetchSprintIssues::class),
        app(App\Actions\Jira\ImportSprintTasks::class),
    );

    $organization->run(function () use ($project) {
        expect(ProjectJiraLink::query()->where('project_id', $project->id)->exists())->toBeFalse()
            ->and(Task::query()->where('project_id', $project->id)->count())->toBe(0);
    });
});
