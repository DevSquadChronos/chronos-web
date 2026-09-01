<?php

declare(strict_types = 1);

use App\Enums\JiraSyncStatus;
use App\Models\JiraConnection;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

test('a manager connects Jira, picks a board and imports the sprint end to end', function () {
    Http::fake([
        '*/rest/agile/1.0/board?*'         => Http::response(['values' => [['id' => 1785, 'name' => 'HSP board']]]),
        '*/rest/agile/1.0/board/*/sprint*' => Http::response(['values' => [['id' => 16815, 'name' => 'Sprint 1']]]),
        '*/rest/agile/1.0/sprint/*/issue*' => Http::response([
            'isLast' => true,
            'issues' => [
                ['id' => '1', 'key' => 'HSP-1', 'fields' => ['summary' => 'Task one']],
                ['id' => '2', 'key' => 'HSP-2', 'fields' => ['summary' => 'Task two']],
            ],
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
            'linked_by_user_id'  => $owner->id,
        ]);

        return $project;
    });

    actingAs($owner)->post(route('projects.jira.board.store', [
        'organization' => $organization->slug,
        'project'      => $project->id,
    ]), ['board_id' => '1785', 'board_name' => 'HSP board'])->assertRedirect();

    actingAs($owner)->post(route('projects.jira.sprintImport.store', [
        'organization' => $organization->slug,
        'project'      => $project->id,
    ]))->assertRedirect();

    $organization->run(function () use ($project) {
        expect(Task::query()->where('project_id', $project->id)->count())->toBe(2)
            ->and(ProjectJiraLink::query()->where('project_id', $project->id)->sole()->sync_status)
            ->toBe(JiraSyncStatus::Completed->value);
    });

    // Re-importing must not duplicate.
    actingAs($owner)->post(route('projects.jira.sprintImport.store', [
        'organization' => $organization->slug,
        'project'      => $project->id,
    ]))->assertRedirect();

    $organization->run(function () use ($project) {
        expect(Task::query()->where('project_id', $project->id)->count())->toBe(2);
    });
});
