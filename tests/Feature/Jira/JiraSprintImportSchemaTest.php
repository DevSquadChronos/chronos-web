<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\ProjectJiraLink;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

test('project_jira_links has the new sync columns', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        expect(Schema::hasColumns('project_jira_links', [
            'jira_board_id',
            'jira_board_name',
            'sync_status',
            'last_synced_at',
            'last_sync_summary',
            'last_sync_error',
        ]))->toBeTrue();

        $link = ProjectJiraLink::factory()->create();
        $link->refresh();

        expect($link->sync_status)->toBe('idle');
    });
});

test('tasks has jira issue reference columns with a unique composite index', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        expect(Schema::hasColumns('tasks', ['jira_issue_id', 'jira_issue_key']))->toBeTrue();

        $project = Project::factory()->create();

        Task::factory()->create(['project_id' => $project->id, 'jira_issue_id' => '10001']);

        expect(fn() => Task::factory()->create(['project_id' => $project->id, 'jira_issue_id' => '10001']))
            ->toThrow(Illuminate\Database\QueryException::class);
    });
});
