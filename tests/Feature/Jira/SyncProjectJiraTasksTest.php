<?php

declare(strict_types = 1);

use App\Actions\Jira\SyncJiraProjects;
use App\Actions\Jira\SyncProjectJiraTasks;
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

/**
 * Two Chronos projects: A has the Jira projects 10001 and 10002, B has 10003, and 10004 is linked to nothing.
 * Every Jira project holds one open task that the scoped sync of A must leave alone unless it belongs to A.
 *
 * @return array{connection: JiraConnection, projectA: Project, projectB: Project, jiraProjects: array<string, JiraProject>}
 */
function seedScopedJiraProjects(): array
{
    $projectA   = Project::factory()->create();
    $projectB   = Project::factory()->create();
    $connection = JiraConnection::factory()->syncing()->create(['last_synced_at' => now()->subDays(2)]);

    $jiraProjects = [
        '10001' => JiraProject::factory()->for($connection)->linkedTo($projectA)->syncedAt(now()->subDays(2))->create(['jira_id' => '10001', 'key' => 'WEB', 'name' => 'Website']),
        '10002' => JiraProject::factory()->for($connection)->linkedTo($projectA)->syncedAt(now()->subDays(2))->create(['jira_id' => '10002', 'key' => 'SUP', 'name' => 'Support']),
        '10003' => JiraProject::factory()->for($connection)->linkedTo($projectB)->syncedAt(now()->subDays(2))->create(['jira_id' => '10003', 'key' => 'APP', 'name' => 'Mobile app']),
        '10004' => JiraProject::factory()->for($connection)->syncedAt(now()->subDays(2))->create(['jira_id' => '10004', 'key' => 'OPS', 'name' => 'Operations']),
    ];

    foreach ($jiraProjects as $jiraId => $jiraProject) {
        JiraTask::factory()->for($jiraProject)->create(['jira_id' => "9{$jiraId}", 'key' => "{$jiraProject->key}-1", 'name' => "Open task of {$jiraProject->key}"]);
    }

    return ['connection' => $connection, 'projectA' => $projectA, 'projectB' => $projectB, 'jiraProjects' => $jiraProjects];
}

function fakeScopedJiraSite(array $doneIssueIds = [], array $sprints = []): void
{
    fakeJiraSite(
        [jiraProjectPayload('10001', 'WEB', 'Website'), jiraProjectPayload('10002', 'SUP', 'Support'), jiraProjectPayload('10003', 'APP', 'Mobile app'), jiraProjectPayload('10004', 'OPS', 'Operations')],
        [
            jiraIssuePayload('910001', 'WEB-1', 'Open task of WEB renamed', '10001', ['customfield_10016' => 3]),
            jiraIssuePayload('910002', 'SUP-1', 'Open task of SUP', '10002'),
            jiraIssuePayload('910003', 'APP-1', 'Renamed in Jira', '10003'),
            jiraIssuePayload('910004', 'OPS-1', 'Renamed in Jira', '10004'),
            jiraIssuePayload('20005', 'WEB-5', 'Brand new', '10001'),
        ],
        doneIssueIds: $doneIssueIds,
        sprints: $sprints,
    );
}

function jqlOfProject(Request $request, string $jiraProjectId): bool
{
    return str_contains($request->url(), '/search/jql') && str_starts_with($request->data()['jql'], "project = {$jiraProjectId} AND");
}

test('only the jira projects linked to the project are fetched', function (): void {
    fakeScopedJiraSite();

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        ['connection' => $connection, 'projectA' => $projectA] = seedScopedJiraProjects();

        app(SyncProjectJiraTasks::class)->handle($connection, $projectA);
    });

    Http::assertSent(fn(Request $request) => jqlOfProject($request, '10001'));
    Http::assertSent(fn(Request $request) => jqlOfProject($request, '10002'));
    Http::assertNotSent(fn(Request $request) => jqlOfProject($request, '10003'));
    Http::assertNotSent(fn(Request $request) => jqlOfProject($request, '10004'));
    Http::assertNotSent(fn(Request $request) => str_contains($request->url(), '/project/search'));
});

test('the sync writes the issues of the linked jira projects and drops their vanished open tasks', function (): void {
    fakeScopedJiraSite();

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        ['connection' => $connection, 'projectA' => $projectA, 'jiraProjects' => $jiraProjects] = seedScopedJiraProjects();

        JiraTask::factory()->for($jiraProjects['10001'])->create(['jira_id' => '20099', 'key' => 'WEB-99', 'name' => 'Gone from Jira']);
        JiraTask::factory()->for($jiraProjects['10001'])->completed()->create(['jira_id' => '20098', 'key' => 'WEB-98', 'name' => 'Done long ago']);

        app(SyncProjectJiraTasks::class)->handle($connection, $projectA);

        expect(JiraTask::query()->where('jira_project_id', $jiraProjects['10001']->id)->orderBy('key')->pluck('key')->all())->toBe(['WEB-1', 'WEB-5', 'WEB-98'])
            ->and(JiraTask::query()->where('key', 'WEB-1')->value('name'))->toBe('Open task of WEB renamed')
            ->and(JiraTask::query()->where('key', 'WEB-1')->value('estimate_points'))->toBe(3.0)
            ->and(JiraTask::query()->where('key', 'SUP-1')->exists())->toBeTrue();
    });
});

test('an issue stored while the sync fetches is kept with its task, though the fetched list misses it', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        ['connection' => $connection, 'projectA' => $projectA, 'jiraProjects' => $jiraProjects] = seedScopedJiraProjects();

        JiraTask::factory()->for($jiraProjects['10001'])->create(['jira_id' => '20099', 'key' => 'WEB-99', 'name' => 'Gone from Jira']);

        $importedTaskId = null;

        fakeJiraSite(
            [jiraProjectPayload('10001', 'WEB', 'Website'), jiraProjectPayload('10002', 'SUP', 'Support')],
            [jiraIssuePayload('910001', 'WEB-1', 'Open task of WEB', '10001'), jiraIssuePayload('910002', 'SUP-1', 'Open task of SUP', '10002')],
            beforeLastIssuesPage: function () use ($jiraProjects, $projectA, &$importedTaskId): void {
                $this->travel(1)->seconds();

                $jiraTask       = JiraTask::factory()->for($jiraProjects['10001'])->create(['jira_id' => '20077', 'key' => 'WEB-77', 'name' => 'Imported by a start link']);
                $importedTaskId = Task::factory()->for($projectA)->fromJira($jiraTask)->create()->id;
            },
        );

        app(SyncProjectJiraTasks::class)->handle($connection, $projectA);

        expect(JiraTask::query()->where('jira_project_id', $jiraProjects['10001']->id)->orderBy('key')->pluck('key')->all())->toBe(['WEB-1', 'WEB-77'])
            ->and(Task::query()->find($importedTaskId)?->jira_task_id)->toBe(JiraTask::query()->where('key', 'WEB-77')->value('id'));
    });
});

test('the jira tasks, jira projects, chronos tasks and time entries of other projects are untouched', function (): void {
    fakeScopedJiraSite(doneIssueIds: ['910003', '30001', '30002']);

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        ['connection' => $connection, 'projectA' => $projectA, 'projectB' => $projectB, 'jiraProjects' => $jiraProjects] = seedScopedJiraProjects();

        $jiraTaskOfB   = JiraTask::query()->where('jira_project_id', $jiraProjects['10003']->id)->sole();
        $taskOfB       = Task::factory()->fromJira($jiraTaskOfB)->create(['project_id' => $projectB->id]);
        $retiredTaskB  = Task::factory()->retiredFromJira()->create(['project_id' => $projectB->id, 'jira_issue_id' => '30002']);
        $retiredTaskA  = Task::factory()->retiredFromJira()->create(['project_id' => $projectA->id, 'jira_issue_id' => '30001']);
        $timeEntryOfB  = TimeEntry::factory()->forTask($taskOfB)->create();
        $timeEntryOfRB = TimeEntry::factory()->forTask($retiredTaskB)->create();

        $untouchedJiraProjects = JiraProject::query()->whereIn('jira_id', ['10003', '10004'])->orderBy('jira_id')->get(['id', 'jira_id', 'key', 'name', 'project_id', 'last_synced_at'])->toArray();
        $untouchedJiraTasks    = JiraTask::query()->whereIn('jira_project_id', [$jiraProjects['10003']->id, $jiraProjects['10004']->id])->orderBy('jira_id')->get()->toArray();
        $taskOfBBefore         = $taskOfB->refresh()->toArray();

        app(SyncProjectJiraTasks::class)->handle($connection, $projectA);

        expect(JiraProject::query()->count())->toBe(4)
            ->and(JiraProject::query()->whereIn('jira_id', ['10003', '10004'])->orderBy('jira_id')->get(['id', 'jira_id', 'key', 'name', 'project_id', 'last_synced_at'])->toArray())->toBe($untouchedJiraProjects)
            ->and(JiraTask::query()->whereIn('jira_project_id', [$jiraProjects['10003']->id, $jiraProjects['10004']->id])->orderBy('jira_id')->get()->toArray())->toBe($untouchedJiraTasks)
            ->and($taskOfB->refresh()->toArray())->toBe($taskOfBBefore)
            ->and($retiredTaskB->refresh()->completed_at)->toBeNull()
            ->and($retiredTaskA->refresh()->completed_at)->not->toBeNull()
            ->and($timeEntryOfB->fresh())->not->toBeNull()
            ->and($timeEntryOfRB->fresh())->not->toBeNull();
    });
});

test('the done lookup asks only about the open jira tasks of this project', function (): void {
    fakeScopedJiraSite();

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        ['connection' => $connection, 'projectA' => $projectA, 'projectB' => $projectB] = seedScopedJiraProjects();

        Task::factory()->retiredFromJira()->create(['project_id' => $projectA->id, 'jira_issue_id' => '30001']);
        Task::factory()->retiredFromJira()->create(['project_id' => $projectB->id, 'jira_issue_id' => '30002']);

        app(SyncProjectJiraTasks::class)->handle($connection, $projectA);
    });

    Http::assertSent(fn(Request $request) => isDoneLookup($request) && $request->data()['jql'] === 'id in (30001) AND statusCategory = Done');
});

test('the scoped sync refreshes the sprint state of the synced projects only', function (): void {
    fakeScopedJiraSite(sprints: ['42' => jiraSprintPayload(42, 'closed', '2026-10-20T09:00:00.000Z', '2026-11-03T09:00:00.000Z')]);

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        ['connection' => $connection, 'projectA' => $projectA, 'jiraProjects' => $jiraProjects] = seedScopedJiraProjects();

        foreach (['10001' => 'WEB-8', '10003' => 'APP-8'] as $jiraId => $key) {
            JiraTask::factory()->for($jiraProjects[$jiraId])->completed(now()->subDays(120))->inSprint('42', 'Sprint 42', now()->subDays(140), JiraSprintState::Active)->create(['key' => $key]);
        }

        app(SyncProjectJiraTasks::class)->handle($connection, $projectA);

        expect(JiraTask::query()->where('key', 'WEB-8')->sole()->sprint_state)->toBe(JiraSprintState::Closed)
            ->and(JiraTask::query()->where('key', 'APP-8')->sole()->sprint_state)->toBe(JiraSprintState::Active);
    });
});

test('the scoped sync stamps the synced projects only and never the connection', function (): void {
    $this->freezeTime();

    fakeScopedJiraSite();

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        ['connection' => $connection, 'projectA' => $projectA] = seedScopedJiraProjects();
        $lastSyncedAt                                          = $connection->last_synced_at->toDateTimeString();

        app(SyncProjectJiraTasks::class)->handle($connection, $projectA);

        $connection->refresh();

        expect($connection->sync_status)->toBe(JiraSyncStatus::Completed)
            ->and($connection->last_sync_error)->toBeNull()
            ->and($connection->last_synced_at->toDateTimeString())->toBe($lastSyncedAt)
            ->and(JiraProject::query()->whereIn('jira_id', ['10001', '10002'])->pluck('last_synced_at')->map->toDateTimeString()->unique()->all())->toBe([now()->toDateTimeString()])
            ->and(JiraProject::query()->whereIn('jira_id', ['10003', '10004'])->pluck('last_synced_at')->map->toDateTimeString()->unique()->all())->toBe([now()->subDays(2)->toDateTimeString()]);
    });
});

test('the closed issue window reaches back to the oldest sync of the scoped projects and never under 90 days', function (?int $firstSyncedDaysAgo, ?int $secondSyncedDaysAgo, int $expectedDaysAgo): void {
    $this->freezeTime();

    fakeScopedJiraSite();

    $organization = Organization::factory()->create();

    $organization->run(function () use ($firstSyncedDaysAgo, $secondSyncedDaysAgo): void {
        ['connection' => $connection, 'projectA' => $projectA, 'jiraProjects' => $jiraProjects] = seedScopedJiraProjects();

        $jiraProjects['10001']->update(['last_synced_at' => $firstSyncedDaysAgo === null ? null : now()->subDays($firstSyncedDaysAgo)]);
        $jiraProjects['10002']->update(['last_synced_at' => $secondSyncedDaysAgo === null ? null : now()->subDays($secondSyncedDaysAgo)]);
        $jiraProjects['10004']->update(['last_synced_at' => now()->subDays(400)]);

        app(SyncProjectJiraTasks::class)->handle($connection, $projectA);
    });

    $since = now()->subDays($expectedDaysAgo)->toDateString();

    foreach (['10001', '10002'] as $jiraProjectId) {
        Http::assertSent(fn(Request $request) => jqlOfProject($request, $jiraProjectId)
            && str_ends_with($request->data()['jql'], "statusCategoryChangedDate >= \"{$since}\")"));
    }
})->with([
    'both synced recently'                => [10, 20, 90],
    'the oldest decides'                  => [10, 200, 201],
    'one never synced'                    => [null, 200, 90],
    'both never synced'                   => [null, null, 90],
    'an unrelated project is not counted' => [100, 150, 151],
]);

test('a jira failure marks the connection failed and changes no data', function (int $status, string $message): void {
    Http::fake(['api.atlassian.com/ex/jira/*' => Http::response([], $status)]);

    $organization = Organization::factory()->create();

    $organization->run(function () use ($message): void {
        ['connection' => $connection, 'projectA' => $projectA] = seedScopedJiraProjects();

        $retiredTask  = Task::factory()->retiredFromJira()->create(['project_id' => $projectA->id, 'jira_issue_id' => '30001']);
        $jiraTasks    = JiraTask::query()->orderBy('jira_id')->get()->toArray();
        $jiraProjects = JiraProject::query()->orderBy('jira_id')->get()->toArray();
        $lastSyncedAt = $connection->last_synced_at->toDateTimeString();

        app(SyncProjectJiraTasks::class)->handle($connection, $projectA);

        $connection->refresh();

        expect($connection->sync_status)->toBe(JiraSyncStatus::Failed)
            ->and($connection->last_sync_error)->toBe($message)
            ->and($connection->last_synced_at->toDateTimeString())->toBe($lastSyncedAt)
            ->and(JiraTask::query()->orderBy('jira_id')->get()->toArray())->toBe($jiraTasks)
            ->and(JiraProject::query()->orderBy('jira_id')->get()->toArray())->toBe($jiraProjects)
            ->and($retiredTask->refresh()->completed_at)->toBeNull();
    });
})->with([
    'jira down'      => [500, "We couldn't reach Jira. Try syncing again in a few minutes."],
    'access revoked' => [401, 'Chronos lost access to Jira. Disconnect Jira and connect again.'],
]);

test('a failed done lookup marks the connection failed and changes no task', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        ['connection' => $connection, 'projectA' => $projectA] = seedScopedJiraProjects();

        $retiredTask = Task::factory()->retiredFromJira()->create(['project_id' => $projectA->id, 'jira_issue_id' => '30001']);
        $jiraTasks   = JiraTask::query()->orderBy('jira_id')->get()->toArray();

        Http::fake(['api.atlassian.com/ex/jira/*/rest/api/3/search/jql*' => fn(Request $request) => isDoneLookup($request) ? Http::response([], 500) : null]);
        fakeScopedJiraSite();

        app(SyncProjectJiraTasks::class)->handle($connection, $projectA);

        expect($connection->refresh()->sync_status)->toBe(JiraSyncStatus::Failed)
            ->and($retiredTask->refresh()->completed_at)->toBeNull()
            ->and(JiraTask::query()->orderBy('jira_id')->get()->toArray())->toBe($jiraTasks);
    });
});

test('a project without a linked jira project writes nothing and releases the sync lock', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        ['connection' => $connection] = seedScopedJiraProjects();

        $unlinkedProject = Project::factory()->create();
        $jiraTasks       = JiraTask::query()->orderBy('jira_id')->get()->toArray();
        $jiraProjects    = JiraProject::query()->orderBy('jira_id')->get()->toArray();
        $lastSyncedAt    = $connection->last_synced_at->toDateTimeString();

        app(SyncProjectJiraTasks::class)->handle($connection, $unlinkedProject);

        $connection->refresh();

        expect($connection->sync_status)->toBe(JiraSyncStatus::Idle)
            ->and($connection->last_synced_at->toDateTimeString())->toBe($lastSyncedAt)
            ->and(JiraTask::query()->orderBy('jira_id')->get()->toArray())->toBe($jiraTasks)
            ->and(JiraProject::query()->orderBy('jira_id')->get()->toArray())->toBe($jiraProjects);
    });

    Http::assertNothingSent();
});

test('the full sync stamps the last sync time of every jira project', function (): void {
    $this->freezeTime();

    fakeScopedJiraSite();

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        ['connection' => $connection] = seedScopedJiraProjects();

        app(SyncJiraProjects::class)->handle($connection);

        expect(JiraProject::query()->count())->toBe(4)
            ->and(JiraProject::query()->pluck('last_synced_at')->map->toDateTimeString()->unique()->all())->toBe([now()->toDateTimeString()])
            ->and($connection->refresh()->last_synced_at->toDateTimeString())->toBe(now()->toDateTimeString());
    });
});

test('a scoped sync whose connection is deleted meanwhile writes nothing', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        ['connection' => $connection, 'projectA' => $projectA] = seedScopedJiraProjects();

        fakeJiraSite(
            [jiraProjectPayload('10001', 'WEB', 'Website'), jiraProjectPayload('10002', 'SUP', 'Support')],
            [jiraIssuePayload('20005', 'WEB-5', 'Brand new', '10001')],
            beforeLastIssuesPage: fn() => JiraConnection::query()->whereKey($connection->id)->delete(),
        );

        app(SyncProjectJiraTasks::class)->handle($connection, $projectA);

        expect(JiraConnection::query()->exists())->toBeFalse()
            ->and(JiraTask::query()->exists())->toBeFalse()
            ->and(Task::query()->exists())->toBeFalse();
    });
});

test('an issue that moved to another jira project while syncing is left out', function (): void {
    Http::fake([
        'api.atlassian.com/ex/jira/*/rest/api/3/field'       => Http::response([]),
        'api.atlassian.com/ex/jira/*/rest/api/3/search/jql*' => fn(Request $request) => Http::response([
            'issues' => jqlOfProject($request, '10001')
                ? [jiraIssuePayload('20005', 'WEB-5', 'Stays', '10001'), jiraIssuePayload('20006', 'NEW-1', 'Moved away', '10099')]
                : [],
            'isLast' => true,
        ]),
    ]);

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        ['connection' => $connection, 'projectA' => $projectA] = seedScopedJiraProjects();

        app(SyncProjectJiraTasks::class)->handle($connection, $projectA);

        expect(JiraTask::query()->whereIn('jira_id', ['20005', '20006'])->pluck('key')->all())->toBe(['WEB-5']);
    });
});
