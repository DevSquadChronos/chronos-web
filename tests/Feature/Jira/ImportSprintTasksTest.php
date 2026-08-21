<?php

declare(strict_types = 1);

use App\Actions\Jira\ImportSprintTasks;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

function sprintIssue(array $overrides = []): array
{
    return [
        'id'            => '10050',
        'key'           => 'HSP-42',
        'title'         => 'Fix the login bug',
        'description'   => 'Users cannot log in.',
        'assigneeEmail' => null,
        ...$overrides,
    ];
}

test('it creates a task per new issue and reports the summary', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        $project = Project::factory()->create();

        $summary = new ImportSprintTasks()->handle($project, [sprintIssue()]);

        expect($summary)->toBe(['imported' => 1, 'skipped' => 0]);

        $task = Task::query()->where('project_id', $project->id)->sole();

        expect($task->title)->toBe('Fix the login bug')
            ->and($task->jira_issue_id)->toBe('10050')
            ->and($task->jira_issue_key)->toBe('HSP-42');
    });
});

test('re-importing the same issue does not duplicate it and counts as skipped', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        $project = Project::factory()->create();
        Task::factory()->create(['project_id' => $project->id, 'jira_issue_id' => '10050']);

        $summary = new ImportSprintTasks()->handle($project, [sprintIssue(['title' => 'Updated title'])]);

        expect($summary)->toBe(['imported' => 0, 'skipped' => 1])
            ->and(Task::query()->where('project_id', $project->id)->count())->toBe(1)
            ->and(Task::query()->where('project_id', $project->id)->sole()->title)->toBe('Updated title');
    });
});

test('it maps the assignee by case-insensitive e-mail match', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        $project = Project::factory()->create();
        $user    = User::factory()->create(['email' => 'Ada@Acme.com']);

        new ImportSprintTasks()->handle($project, [sprintIssue(['assigneeEmail' => 'ada@acme.com'])]);

        expect(Task::query()->where('project_id', $project->id)->sole()->assigned_user_id)->toBe($user->id);
    });
});

test('an issue with no matching local user imports without an assignee', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        $project = Project::factory()->create();

        new ImportSprintTasks()->handle($project, [sprintIssue(['assigneeEmail' => 'nobody@acme.com'])]);

        expect(Task::query()->where('project_id', $project->id)->sole()->assigned_user_id)->toBeNull();
    });
});
