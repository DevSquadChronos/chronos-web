<?php

declare(strict_types = 1);

use App\Actions\Jira\ImportSprintTasks;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Jira\Data\JiraIssue;
use Illuminate\Support\Facades\DB;

/** @param array{id?: string, key?: string, title?: string, description?: ?string, assigneeEmail?: ?string, reporterEmail?: ?string, estimateSeconds?: ?int} $overrides */
function sprintIssue(array $overrides = []): JiraIssue
{
    return new JiraIssue(
        id: $overrides['id'] ?? '10050',
        key: $overrides['key'] ?? 'HSP-42',
        title: $overrides['title'] ?? 'Fix the login bug',
        description: $overrides['description'] ?? 'Users cannot log in.',
        assigneeEmail: $overrides['assigneeEmail'] ?? null,
        reporterEmail: $overrides['reporterEmail'] ?? null,
        estimateSeconds: $overrides['estimateSeconds'] ?? null,
    );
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

test('it stores the original estimate from Jira in seconds', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        $project = Project::factory()->create();

        new ImportSprintTasks()->handle($project, [sprintIssue(['estimateSeconds' => 36000])]);

        expect(Task::query()->where('project_id', $project->id)->sole()->estimate_seconds)->toBe(36000);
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

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $user->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        new ImportSprintTasks()->handle($project, [sprintIssue(['assigneeEmail' => 'ada@acme.com'])]);

        expect(Task::query()->where('project_id', $project->id)->sole()->assigneeIds())->toBe([$user->id]);
    });
});

test('it maps the reporter by case-insensitive e-mail match', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        $project = Project::factory()->create();
        $user    = User::factory()->create(['email' => 'Ada@Acme.com']);

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $user->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        new ImportSprintTasks()->handle($project, [sprintIssue(['reporterEmail' => 'ada@acme.com'])]);

        expect(Task::query()->where('project_id', $project->id)->sole()->requested_by_user_id)->toBe($user->id);
    });
});

test('an issue reported by a user who is not a project member imports without a requester', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $outsider = User::factory()->create(['email' => 'outsider@other-org.com']);

    $organization->run(function () use ($outsider) {
        $project = Project::factory()->create();

        new ImportSprintTasks()->handle($project, [sprintIssue(['reporterEmail' => 'outsider@other-org.com'])]);

        $task = Task::query()->where('project_id', $project->id)->sole();

        expect($task->requested_by_user_id)->toBeNull()
            ->and($task->requested_by_user_id)->not->toBe($outsider->id);
    });
});

test('an issue assigned to a user who is not a project member imports without an assignee', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $outsider = User::factory()->create(['email' => 'outsider@other-org.com']);

    $organization->run(function () use ($outsider) {
        $project = Project::factory()->create();

        new ImportSprintTasks()->handle($project, [sprintIssue(['assigneeEmail' => 'outsider@other-org.com'])]);

        $task = Task::query()->where('project_id', $project->id)->sole();

        expect($task->assigneeIds())->toBe([]);
    });
});

test('an issue with no matching local user imports without an assignee', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () {
        $project = Project::factory()->create();

        new ImportSprintTasks()->handle($project, [sprintIssue(['assigneeEmail' => 'nobody@acme.com'])]);

        expect(Task::query()->where('project_id', $project->id)->sole()->assigneeIds())->toBe([]);
    });
});
