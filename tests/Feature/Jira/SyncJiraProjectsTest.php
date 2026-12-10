<?php

declare(strict_types = 1);

use App\Actions\Jira\SyncJiraProjects;
use App\Enums\JiraSprintState;
use App\Enums\JiraSyncStatus;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

require_once __DIR__ . '/../../Support/JiraSite.php';

beforeEach(function (): void {
    Http::preventStrayRequests();
});

function fakeDefaultJiraSite(?Closure $beforeLastIssuesPage = null): void
{
    fakeJiraSite(
        [jiraProjectPayload('10001', 'WEB', 'Website'), jiraProjectPayload('10002', 'SUP', 'Support desk')],
        [
            jiraIssuePayload('20001', 'WEB-1', 'Build the header', '10001', ['customfield_10016' => 3]),
            jiraIssuePayload('20002', 'WEB-2', 'Fix the footer', '10001', ['customfield_10026' => 0.5]),
            jiraIssuePayload('20003', 'WEB-3', 'Write copy', '10001', ['customfield_10016' => null]),
            jiraIssuePayload('20004', 'SUP-1', 'Answer tickets', '10002'),
        ],
        $beforeLastIssuesPage,
    );
}

test('a first sync stores every project and open task of the site', function (): void {
    fakeDefaultJiraSite();

    $organization = Organization::factory()->create();

    $organization->run(function () use ($organization): void {
        $connection = JiraConnection::factory()->syncing()->create(['cloud_id' => 'cloud-1', 'access_token' => 'bearer-token']);

        app(SyncJiraProjects::class)->handle($connection);

        $projects = JiraProject::query()->orderBy('jira_id')->get();
        $tasks    = JiraTask::query()->orderBy('jira_id')->get();

        expect($projects->pluck('key')->all())->toBe(['WEB', 'SUP'])
            ->and($projects->pluck('name')->all())->toBe(['Website', 'Support desk'])
            ->and($projects->pluck('is_new')->unique()->all())->toBe([false])
            ->and($projects->pluck('organization_id')->unique()->all())->toBe([$organization->id])
            ->and($tasks->pluck('key')->all())->toBe(['WEB-1', 'WEB-2', 'WEB-3', 'SUP-1'])
            ->and($tasks->pluck('estimate_points')->all())->toBe([3.0, 0.5, null, null])
            ->and($tasks->pluck('organization_id')->unique()->all())->toBe([$organization->id])
            ->and($tasks->last()->jira_project_id)->toBe($projects->last()->id)
            ->and($tasks->first()->jira_project_id)->toBe($projects->first()->id);

        $connection->refresh();

        expect($connection->sync_status)->toBe(JiraSyncStatus::Completed)
            ->and($connection->last_synced_at)->not->toBeNull()
            ->and($connection->last_sync_error)->toBeNull();
    });

    Http::assertSent(fn(Request $request) => str_contains($request->url(), '/search/jql')
        && $request->data()['jql'] === 'project = 10001 AND (statusCategory != Done OR statusCategoryChangedDate >= "' . now()->subDays(90)->toDateString() . '")'
        && $request->data()['fields'] === 'summary,project,issuetype,status,statuscategorychangedate,parent,customfield_10016,customfield_10026,customfield_10020');

    foreach (Http::recorded() as [$request]) {
        expect($request->url())->toStartWith('https://api.atlassian.com/ex/jira/cloud-1/rest/api/3/')
            ->and($request->header('Authorization'))->toBe(['Bearer bearer-token']);
    }
});

test('a failed sync records the reason and writes nothing', function (int $status, string $message): void {
    Http::fake(['api.atlassian.com/ex/jira/*' => Http::response([], $status)]);

    $organization = Organization::factory()->create();

    $organization->run(function () use ($message): void {
        $connection = JiraConnection::factory()->syncing()->create();

        app(SyncJiraProjects::class)->handle($connection);

        $connection->refresh();

        expect($connection->sync_status)->toBe(JiraSyncStatus::Failed)
            ->and($connection->last_sync_error)->toBe($message)
            ->and($connection->last_synced_at)->toBeNull()
            ->and(JiraProject::query()->exists())->toBeFalse();
    });
})->with([
    'jira down'      => [500, "We couldn't reach Jira. Try syncing again in a few minutes."],
    'access revoked' => [401, 'Chronos lost access to Jira. Disconnect Jira and connect again.'],
]);

test('a sync whose connection is deleted meanwhile writes nothing', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection = JiraConnection::factory()->syncing()->create();

        fakeDefaultJiraSite(fn() => JiraConnection::query()->whereKey($connection->id)->delete());

        app(SyncJiraProjects::class)->handle($connection);

        expect(JiraConnection::query()->exists())->toBeFalse()
            ->and(JiraProject::query()->exists())->toBeFalse()
            ->and(JiraTask::query()->exists())->toBeFalse();
    });
});

test('a later sync marks only new projects as new and clears the mark next time', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection = JiraConnection::factory()->synced()->create();
        JiraProject::factory()->for($connection)->create(['jira_id' => '10001', 'key' => 'WEB', 'name' => 'Website']);

        fakeDefaultJiraSite();
        app(SyncJiraProjects::class)->handle($connection);

        expect(JiraProject::query()->pluck('is_new', 'key')->all())->toBe(['WEB' => false, 'SUP' => true]);

        fakeDefaultJiraSite();
        app(SyncJiraProjects::class)->handle($connection->refresh());

        expect(JiraProject::query()->pluck('is_new', 'key')->all())->toBe(['WEB' => false, 'SUP' => false]);
    });
});

test('a later sync updates, moves and removes tasks and projects to match jira', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection = JiraConnection::factory()->synced()->create();
        $web        = JiraProject::factory()->for($connection)->create(['jira_id' => '10001', 'key' => 'WEB', 'name' => 'Website']);
        $sup        = JiraProject::factory()->for($connection)->create(['jira_id' => '10002', 'key' => 'SUP', 'name' => 'Support']);
        $gone       = JiraProject::factory()->for($connection)->create(['jira_id' => '10003', 'key' => 'OLD', 'name' => 'Old']);

        JiraTask::factory()->for($web)->create(['jira_id' => '20001', 'key' => 'WEB-1', 'name' => 'Old name']);
        JiraTask::factory()->for($web)->create(['jira_id' => '20002', 'key' => 'WEB-2', 'name' => 'Moves']);
        JiraTask::factory()->for($web)->create(['jira_id' => '20009', 'key' => 'WEB-9', 'name' => 'Done now']);
        JiraTask::factory()->for($gone)->create(['jira_id' => '20010', 'key' => 'OLD-1', 'name' => 'Gone']);

        $trackedTask = Task::factory()->create(['jira_issue_id' => '20009', 'jira_issue_key' => 'WEB-9']);
        $timeEntry   = TimeEntry::factory()->create(['task_id' => $trackedTask->id, 'project_id' => $trackedTask->project_id]);

        fakeJiraSite(
            [jiraProjectPayload('10001', 'WEB', 'Website'), jiraProjectPayload('10002', 'SUP', 'Support desk')],
            [
                jiraIssuePayload('20001', 'WEB-1', 'New name', '10001', ['customfield_10016' => 5]),
                jiraIssuePayload('20002', 'SUP-7', 'Moves', '10002'),
            ],
        );

        app(SyncJiraProjects::class)->handle($connection);

        expect(JiraProject::query()->orderBy('jira_id')->pluck('name', 'key')->all())->toBe(['WEB' => 'Website', 'SUP' => 'Support desk'])
            ->and(JiraProject::query()->whereKey($gone->id)->exists())->toBeFalse()
            ->and(JiraTask::query()->orderBy('jira_id')->get(['jira_id', 'key', 'name', 'estimate_points', 'jira_project_id'])->toArray())->toBe([
                ['jira_id' => '20001', 'key' => 'WEB-1', 'name' => 'New name', 'estimate_points' => 5.0, 'jira_project_id' => $web->id],
                ['jira_id' => '20002', 'key' => 'SUP-7', 'name' => 'Moves', 'estimate_points' => null, 'jira_project_id' => $sup->id],
            ])
            ->and($trackedTask->fresh())->not->toBeNull()
            ->and($timeEntry->fresh())->not->toBeNull();
    });
});

test('the first successful sync after a failed one marks nothing new', function (): void {
    fakeDefaultJiraSite();

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection = JiraConnection::factory()->failed('Jira was down.')->create();

        app(SyncJiraProjects::class)->handle($connection);

        expect(JiraProject::query()->where('is_new', true)->exists())->toBeFalse()
            ->and(JiraProject::query()->count())->toBe(2);
    });
});

test('a failed later sync keeps the previous copy and last sync time', function (): void {
    Http::fake(['api.atlassian.com/ex/jira/*' => Http::response([], 503)]);

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection = JiraConnection::factory()->synced()->create(['last_synced_at' => now()->subDay()]);
        $project    = JiraProject::factory()->for($connection)->create();
        JiraTask::factory()->for($project)->create();
        $lastSyncedAt = $connection->last_synced_at->toDateTimeString();

        app(SyncJiraProjects::class)->handle($connection);

        $connection->refresh();

        expect($connection->sync_status)->toBe(JiraSyncStatus::Failed)
            ->and($connection->last_synced_at->toDateTimeString())->toBe($lastSyncedAt)
            ->and(JiraProject::query()->count())->toBe(1)
            ->and(JiraTask::query()->count())->toBe(1);
    });
});

test('a linked jira project keeps its link when a later sync renames it', function (): void {
    fakeDefaultJiraSite();

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        $web        = JiraProject::factory()->for($connection)->linkedTo($project)->create(['jira_id' => '10001', 'key' => 'WEB', 'name' => 'Old website']);

        app(SyncJiraProjects::class)->handle($connection);

        expect($web->refresh()->name)->toBe('Website')
            ->and($web->project_id)->toBe($project->id);
    });
});

test('a sync keeps the tasks of a linked jira project in step and never loses tracked time', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        $web        = JiraProject::factory()->for($connection)->linkedTo($project)->create(['jira_id' => '10001', 'key' => 'WEB', 'name' => 'Website']);
        $done       = JiraTask::factory()->for($web)->create(['jira_id' => '20009', 'key' => 'WEB-9', 'name' => 'Done now']);
        $doneTask   = Task::factory()->fromJira($done)->create(['project_id' => $project->id]);
        $reopened   = Task::factory()->retiredFromJira()->create(['project_id' => $project->id, 'jira_issue_id' => '20001', 'jira_issue_key' => 'WEB-1']);
        TimeEntry::factory()->forTask($doneTask)->create();
        TimeEntry::factory()->forTask($reopened)->create();

        fakeDefaultJiraSite();
        app(SyncJiraProjects::class)->handle($connection);

        expect(Task::query()->whereNotNull('jira_task_id')->orderBy('jira_issue_key')->pluck('jira_issue_key')->all())->toBe(['WEB-1', 'WEB-2', 'WEB-3'])
            ->and(Task::query()->where('project_id', $project->id)->where('is_from_jira', true)->count())->toBe(4)
            ->and($doneTask->refresh()->jira_task_id)->toBeNull()
            ->and($reopened->refresh()->jira_task_id)->not->toBeNull()
            ->and($reopened->title)->toBe('Build the header')
            ->and(TimeEntry::query()->where('task_id', $doneTask->id)->count())->toBe(1)
            ->and(TimeEntry::query()->where('task_id', $reopened->id)->count())->toBe(1);
    });
});

test('a failed sync leaves every task as it was', function (): void {
    Http::fake(['api.atlassian.com/ex/jira/*' => Http::response([], 503)]);

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        $jiraTask   = JiraTask::factory()->for(JiraProject::factory()->for($connection)->linkedTo($project))->create();
        $task       = Task::factory()->fromJira($jiraTask)->create(['project_id' => $project->id]);

        app(SyncJiraProjects::class)->handle($connection);

        expect($task->refresh()->jira_task_id)->toBe($jiraTask->id)
            ->and(Task::query()->count())->toBe(1);
    });
});

function jiraDoneFields(string $completedAt): array
{
    return ['status' => ['statusCategory' => ['key' => 'done']], 'statuscategorychangedate' => $completedAt];
}

test('a sync stores when an issue was completed, its sprint, its type and its epic', function (): void {
    fakeJiraSite([jiraProjectPayload('10001', 'WEB', 'Website')], [
        jiraIssuePayload('20001', 'WEB-1', 'Still open', '10001', ['status' => ['statusCategory' => ['key' => 'indeterminate']], 'statuscategorychangedate' => '2026-10-01T10:00:00.000+0000']),
        jiraIssuePayload('20002', 'WEB-2', 'Shipped', '10001', [
            ...jiraDoneFields('2026-10-21T14:30:00.000+0000'),
            'customfield_10016' => 8,
            'issuetype'         => ['name' => 'Story', 'hierarchyLevel' => 0],
            'customfield_10020' => [
                jiraSprintPayload(41, 'closed', '2026-10-06T09:00:00.000Z', '2026-10-20T09:00:00.000Z'),
                jiraSprintPayload(42, 'active', '2026-10-20T09:00:00.000Z', '2026-11-03T09:00:00.000Z'),
            ],
            'parent' => ['id' => '30001', 'key' => 'WEB-100', 'fields' => ['summary' => 'Reports', 'issuetype' => ['hierarchyLevel' => 1]]],
        ]),
        jiraIssuePayload('20003', 'WEB-3', 'Subtask', '10001', [
            ...jiraDoneFields('2026-10-22T08:00:00.000+0000'),
            'customfield_10020' => null,
            'parent'            => ['id' => '20002', 'key' => 'WEB-2', 'fields' => ['summary' => 'Shipped', 'issuetype' => ['hierarchyLevel' => 0]]],
        ]),
        jiraIssuePayload('20004', 'WEB-100', 'Reports', '10001', ['issuetype' => ['name' => 'Epic', 'hierarchyLevel' => 1]]),
    ]);

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection = JiraConnection::factory()->syncing()->create();

        app(SyncJiraProjects::class)->handle($connection);

        $tasks = JiraTask::query()->get()->keyBy('key');

        expect($tasks['WEB-1']->completed_at)->toBeNull()
            ->and($tasks['WEB-1']->sprint_jira_id)->toBeNull()
            ->and($tasks['WEB-1']->sprint_state)->toBeNull()
            ->and($tasks['WEB-2']->completed_at?->toIso8601String())->toBe('2026-10-21T14:30:00+00:00')
            ->and($tasks['WEB-2']->sprint_jira_id)->toBe('42')
            ->and($tasks['WEB-2']->sprint_name)->toBe('Sprint 42')
            ->and($tasks['WEB-2']->sprint_state)->toBe(JiraSprintState::Active)
            ->and($tasks['WEB-2']->sprint_started_at?->toIso8601String())->toBe('2026-10-20T09:00:00+00:00')
            ->and($tasks['WEB-2']->sprint_ended_at?->toIso8601String())->toBe('2026-11-03T09:00:00+00:00')
            ->and($tasks['WEB-2']->issue_type)->toBe('Story')
            ->and($tasks['WEB-2']->is_epic)->toBeFalse()
            ->and($tasks['WEB-2']->epic_key)->toBe('WEB-100')
            ->and($tasks['WEB-2']->epic_name)->toBe('Reports')
            ->and($tasks['WEB-3']->completed_at)->not->toBeNull()
            ->and($tasks['WEB-3']->sprint_jira_id)->toBeNull()
            ->and($tasks['WEB-3']->epic_key)->toBeNull()
            ->and($tasks['WEB-100']->is_epic)->toBeTrue()
            ->and($tasks['WEB-100']->issue_type)->toBe('Epic');
    });
});

test('a sync closes a sprint whose done issues are older than the sync window', function (): void {
    fakeJiraSite(
        [jiraProjectPayload('10001', 'WEB', 'Website')],
        [],
        sprints: ['42' => jiraSprintPayload(42, 'closed', '2026-10-20T09:00:00.000Z', '2026-11-03T09:00:00.000Z')],
    );

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection  = JiraConnection::factory()->syncing()->create();
        $jiraProject = JiraProject::factory()->for($connection)->create(['jira_id' => '10001', 'key' => 'WEB', 'name' => 'Website']);

        JiraTask::factory()->for($jiraProject)->completed(now()->subDays(120))->inSprint('42', 'Sprint 42', now()->subDays(140), JiraSprintState::Active)->create(['key' => 'WEB-1']);

        app(SyncJiraProjects::class)->handle($connection);

        $tasks = JiraTask::query()->get()->keyBy('key');

        expect($tasks['WEB-1']->sprint_state)->toBe(JiraSprintState::Closed)
            ->and($tasks['WEB-1']->sprint_ended_at?->toIso8601String())->toBe('2026-11-03T09:00:00+00:00');
    });

    Http::assertSent(fn(Request $request) => str_contains($request->url(), '/search/jql') && $request->data()['jql'] === 'sprint = 42');
});

test('a sync takes the state of a sprint from the fetched issues to its stored tasks that were not fetched', function (): void {
    fakeJiraSite([jiraProjectPayload('10001', 'WEB', 'Website')], [
        jiraIssuePayload('20001', 'WEB-1', 'Shipped last week', '10001', [
            ...jiraDoneFields(now()->subDay()->toIso8601String()),
            'customfield_10020' => [jiraSprintPayload(42, 'closed', '2026-10-20T09:00:00.000Z', '2026-11-03T09:00:00.000Z')],
        ]),
    ]);

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection  = JiraConnection::factory()->syncing()->create();
        $jiraProject = JiraProject::factory()->for($connection)->create(['jira_id' => '10001', 'key' => 'WEB', 'name' => 'Website']);

        JiraTask::factory()->for($jiraProject)->completed(now()->subDays(120))->inSprint('42', 'Sprint 42', now()->subDays(140), JiraSprintState::Active)->create(['key' => 'WEB-9']);

        app(SyncJiraProjects::class)->handle($connection);

        expect(JiraTask::query()->where('key', 'WEB-9')->sole()->sprint_state)->toBe(JiraSprintState::Closed);
    });

    Http::assertNotSent(fn(Request $request) => str_contains($request->url(), '/search/jql') && $request->data()['jql'] === 'sprint = 42');
});

test('a sync treats every issue type above a story as an epic', function (int $hierarchyLevel, bool $isEpic): void {
    fakeJiraSite([jiraProjectPayload('10001', 'WEB', 'Website')], [
        jiraIssuePayload('20001', 'WEB-1', 'Issue', '10001', ['issuetype' => ['name' => 'Type', 'hierarchyLevel' => $hierarchyLevel]]),
    ]);

    $organization = Organization::factory()->create();

    $organization->run(function () use ($isEpic): void {
        app(SyncJiraProjects::class)->handle(JiraConnection::factory()->syncing()->create());

        expect(JiraTask::query()->sole()->is_epic)->toBe($isEpic);
    });
})->with([
    'a subtask'     => [-1, false],
    'a story'       => [0, false],
    'an epic'       => [1, true],
    'an initiative' => [2, true],
]);

test('a sync picks the one sprint an issue belongs to', function (bool $done, array $sprints, ?string $expectedSprintId, ?JiraSprintState $expectedState): void {
    $status = $done
        ? jiraDoneFields('2026-10-21T14:30:00.000+0000')
        : ['status' => ['statusCategory' => ['key' => 'indeterminate']]];

    fakeJiraSite([jiraProjectPayload('10001', 'WEB', 'Website')], [
        jiraIssuePayload('20001', 'WEB-1', 'Issue', '10001', [...$status, 'customfield_10020' => $sprints]),
    ]);

    $organization = Organization::factory()->create();

    $organization->run(function () use ($expectedSprintId, $expectedState): void {
        app(SyncJiraProjects::class)->handle(JiraConnection::factory()->syncing()->create());

        $task = JiraTask::query()->firstOrFail();

        expect($task->sprint_jira_id)->toBe($expectedSprintId)
            ->and($task->sprint_state)->toBe($expectedState);
    });
})->with([
    'carried over from a closed sprint to the active one'   => [false, [jiraSprintPayload(41, 'closed', '2026-10-06T09:00:00.000Z', '2026-10-20T09:00:00.000Z'), jiraSprintPayload(42, 'active', '2026-10-20T09:00:00.000Z', '2026-11-03T09:00:00.000Z')], '42', JiraSprintState::Active],
    'the active sprint wins over a later listed closed one' => [false, [jiraSprintPayload(42, 'active', '2026-10-20T09:00:00.000Z', '2026-11-03T09:00:00.000Z'), jiraSprintPayload(41, 'closed', '2026-10-06T09:00:00.000Z', '2026-10-20T09:00:00.000Z')], '42', JiraSprintState::Active],
    'the active sprint wins over a future one'              => [false, [jiraSprintPayload(43, 'future', '2026-11-03T09:00:00.000Z'), jiraSprintPayload(42, 'active', '2026-10-20T09:00:00.000Z', '2026-11-03T09:00:00.000Z')], '42', JiraSprintState::Active],
    'parallel active sprints take the latest start'         => [false, [jiraSprintPayload(42, 'active', '2026-10-20T09:00:00.000Z'), jiraSprintPayload(44, 'active', '2026-10-27T09:00:00.000Z')], '44', JiraSprintState::Active],
    'a future sprint when none is active'                   => [false, [jiraSprintPayload(41, 'closed', '2026-10-06T09:00:00.000Z', '2026-10-20T09:00:00.000Z'), jiraSprintPayload(43, 'future', '2026-11-03T09:00:00.000Z')], '43', JiraSprintState::Future],
    'several future sprints take the earliest start'        => [false, [jiraSprintPayload(45, 'future', '2026-11-17T09:00:00.000Z'), jiraSprintPayload(43, 'future', '2026-11-03T09:00:00.000Z')], '43', JiraSprintState::Future],
    'an open issue with only closed sprints has none'       => [false, [jiraSprintPayload(41, 'closed', '2026-10-06T09:00:00.000Z', '2026-10-20T09:00:00.000Z')], null, null],
    'a done issue takes its most recent closed sprint'      => [true, [jiraSprintPayload(40, 'closed', '2026-09-22T09:00:00.000Z', '2026-10-06T09:00:00.000Z'), jiraSprintPayload(41, 'closed', '2026-10-06T09:00:00.000Z', '2026-10-20T09:00:00.000Z')], '41', JiraSprintState::Closed],
    'a done issue still prefers an active sprint'           => [true, [jiraSprintPayload(41, 'closed', '2026-10-06T09:00:00.000Z', '2026-10-20T09:00:00.000Z'), jiraSprintPayload(42, 'active', '2026-10-20T09:00:00.000Z', '2026-11-03T09:00:00.000Z')], '42', JiraSprintState::Active],
    'a sprint without a state counts as closed'             => [true, [['id' => 41, 'name' => 'Sprint 41', 'startDate' => '2026-10-06T09:00:00.000Z']], '41', JiraSprintState::Closed],
    'no sprint'                                             => [false, [], null, null],
]);

test('a sync keeps completed tasks jira no longer returns and drops open ones', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection = JiraConnection::factory()->synced()->create();
        $web        = JiraProject::factory()->for($connection)->create(['jira_id' => '10001', 'key' => 'WEB', 'name' => 'Website']);

        JiraTask::factory()->for($web)->completed()->create(['jira_id' => '20007', 'key' => 'WEB-7']);
        JiraTask::factory()->for($web)->create(['jira_id' => '20008', 'key' => 'WEB-8']);
        JiraTask::factory()->for($web)->completed()->create(['jira_id' => '20009', 'key' => 'WEB-9']);

        fakeJiraSite([jiraProjectPayload('10001', 'WEB', 'Website')], [
            jiraIssuePayload('20009', 'WEB-9', 'Reopened', '10001', ['status' => ['statusCategory' => ['key' => 'new']]]),
        ]);

        app(SyncJiraProjects::class)->handle($connection);

        expect(JiraTask::query()->orderBy('key')->pluck('key')->all())->toBe(['WEB-7', 'WEB-9'])
            ->and(JiraTask::query()->where('key', 'WEB-7')->value('completed_at'))->not->toBeNull()
            ->and(JiraTask::query()->where('key', 'WEB-9')->value('completed_at'))->toBeNull();
    });
});

test('the closed issue window reaches back to the last successful sync and never under 90 days', function (?int $lastSyncedDaysAgo, int $expectedDaysAgo): void {
    $this->freezeTime();

    fakeDefaultJiraSite();

    $organization = Organization::factory()->create();

    $organization->run(function () use ($lastSyncedDaysAgo): void {
        $connection = JiraConnection::factory()->create([
            'last_synced_at' => $lastSyncedDaysAgo === null ? null : now()->subDays($lastSyncedDaysAgo),
        ]);

        app(SyncJiraProjects::class)->handle($connection);
    });

    $since = now()->subDays($expectedDaysAgo)->toDateString();

    Http::assertSent(fn(Request $request) => str_contains($request->url(), '/search/jql')
        && str_ends_with($request->data()['jql'], "statusCategoryChangedDate >= \"{$since}\")"));
})->with([
    'never synced'        => [null, 90],
    'synced 10 days ago'  => [10, 90],
    'synced 200 days ago' => [200, 201],
]);

test('a sync marks the tasks whose jira issue closed as done', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        JiraProject::factory()->for($connection)->linkedTo($project)->create(['jira_id' => '10001', 'key' => 'WEB', 'name' => 'Website']);
        $taskClosedInJira   = Task::factory()->retiredFromJira()->create(['project_id' => $project->id, 'jira_issue_id' => '20009']);
        $taskDeletedInJira  = Task::factory()->retiredFromJira()->create(['project_id' => $project->id, 'jira_issue_id' => '20010']);
        $manuallyLinkedTask = Task::factory()->create(['project_id' => $project->id, 'jira_issue_id' => '20011']);

        fakeJiraSite([jiraProjectPayload('10001', 'WEB', 'Website')], [jiraIssuePayload('20001', 'WEB-1', 'Open', '10001')], doneIssueIds: ['20009', '20011']);
        app(SyncJiraProjects::class)->handle($connection);

        expect($taskClosedInJira->refresh()->completed_at)->not->toBeNull()
            ->and($taskDeletedInJira->refresh()->completed_at)->toBeNull()
            ->and($manuallyLinkedTask->refresh()->completed_at)->toBeNull()
            ->and(Task::query()->where('jira_issue_id', '20001')->sole()->completed_at)->toBeNull();
    });

    Http::assertSent(fn(Request $request) => isDoneLookup($request)
        && $request->data()['jql'] === 'id in (20009,20010) AND statusCategory = Done'
        && $request->data()['fields'] === 'id');
});

test('a sync marks the task done when its issue comes back closed in the recent window', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        JiraProject::factory()->for($connection)->linkedTo($project)->create(['jira_id' => '10001', 'key' => 'WEB', 'name' => 'Website']);
        $task = Task::factory()->retiredFromJira()->create(['project_id' => $project->id, 'jira_issue_id' => '20009']);

        fakeJiraSite([jiraProjectPayload('10001', 'WEB', 'Website')], [
            jiraIssuePayload('20009', 'WEB-9', 'Shipped', '10001', jiraDoneFields('2026-10-21T14:30:00.000+0000')),
        ]);
        app(SyncJiraProjects::class)->handle($connection);

        expect($task->refresh()->completed_at)->not->toBeNull();
    });

    Http::assertNotSent(isDoneLookup(...));
});

test('a sync does not ask jira again about tasks already done', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        JiraProject::factory()->for($connection)->linkedTo($project)->create(['jira_id' => '10001', 'key' => 'WEB', 'name' => 'Website']);
        $alreadyDoneTask = Task::factory()->retiredFromJira()->completed()->create(['project_id' => $project->id, 'jira_issue_id' => '20009']);

        fakeJiraSite([jiraProjectPayload('10001', 'WEB', 'Website')], [jiraIssuePayload('20001', 'WEB-1', 'Open', '10001')]);
        app(SyncJiraProjects::class)->handle($connection);

        expect($alreadyDoneTask->refresh()->completed_at)->not->toBeNull();
    });

    Http::assertNotSent(isDoneLookup(...));
});

test('a sync asks jira about closed issues in chunks of 100', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        JiraProject::factory()->for($connection)->linkedTo($project)->create(['jira_id' => '10001', 'key' => 'WEB', 'name' => 'Website']);

        foreach (range(30001, 30150) as $issueId) {
            Task::factory()->retiredFromJira()->create(['project_id' => $project->id, 'jira_issue_id' => (string) $issueId]);
        }

        fakeJiraSite([jiraProjectPayload('10001', 'WEB', 'Website')], [], doneIssueIds: ['30001', '30150']);
        app(SyncJiraProjects::class)->handle($connection);

        expect(Task::query()->whereNotNull('completed_at')->orderBy('jira_issue_id')->pluck('jira_issue_id')->all())->toBe(['30001', '30150']);
    });

    $doneLookups = Http::recorded(fn(Request $request) => isDoneLookup($request))->values();

    expect($doneLookups)->toHaveCount(2)
        ->and(substr_count($doneLookups[0][0]->data()['jql'], ',') + 1)->toBe(100)
        ->and(substr_count($doneLookups[1][0]->data()['jql'], ',') + 1)->toBe(50);
});

test('a failed done lookup marks the sync failed and changes no task', function (int $doneLookupStatus): void {
    $organization = Organization::factory()->create();

    $organization->run(function () use ($doneLookupStatus): void {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create();
        JiraProject::factory()->for($connection)->linkedTo($project)->create(['jira_id' => '10001', 'key' => 'WEB', 'name' => 'Website']);
        $taskClosedInJira = Task::factory()->retiredFromJira()->create(['project_id' => $project->id, 'jira_issue_id' => '20009']);
        $alreadyDoneTask  = Task::factory()->retiredFromJira()->completed()->create(['project_id' => $project->id, 'jira_issue_id' => '20008']);

        Http::fake(['api.atlassian.com/ex/jira/*/rest/api/3/search/jql*' => fn(Request $request) => isDoneLookup($request) ? Http::response([], $doneLookupStatus) : null]);
        fakeJiraSite([jiraProjectPayload('10001', 'WEB', 'Website')], [jiraIssuePayload('20001', 'WEB-1', 'Open', '10001')]);

        app(SyncJiraProjects::class)->handle($connection);

        expect($connection->refresh()->sync_status)->toBe(JiraSyncStatus::Failed)
            ->and($taskClosedInJira->refresh()->completed_at)->toBeNull()
            ->and($alreadyDoneTask->refresh()->completed_at)->not->toBeNull()
            ->and(JiraTask::query()->exists())->toBeFalse();
    });
})->with([
    'jira down'      => [500],
    'access revoked' => [401],
]);
