<?php

declare(strict_types = 1);

use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

require_once __DIR__ . '/../../Support/JiraSite.php';

/**
 * @return array{owner: User, organization: Organization, project: Project, jiraProject: JiraProject}
 */
function organizationWithLinkedJiraProjectForStart(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$project, $jiraProject] = $organization->run(function () use ($owner): array {
        $project     = Project::factory()->create();
        $connection  = JiraConnection::factory()->synced()->create(['cloud_id' => 'cloud-1', 'access_token' => 'token', 'token_expires_at' => now()->addHour()]);
        $jiraProject = JiraProject::factory()->for($connection)->linkedTo($project)->create(['jira_id' => '10001']);

        DB::table('project_user')->insert(['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);

        return [$project, $jiraProject];
    });

    return ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'jiraProject' => $jiraProject];
}

function jiraStartUrl(Organization $organization, string $key): string
{
    return route('jira.start-link', ['organization' => $organization->slug, 'key' => $key]);
}

/** @param list<array<string, mixed>> $issues */
function fakeJiraIssueLookup(array $issues): void
{
    Http::preventStrayRequests();
    Http::fake([
        'api.atlassian.com/*/field'       => Http::response([]),
        'api.atlassian.com/*/search/jql*' => Http::response(['issues' => $issues, 'isLast' => true]),
    ]);
}

test('the start link hands the desktop app the existing task of the issue', function (): void {
    Http::preventStrayRequests();

    ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'jiraProject' => $jiraProject] = organizationWithLinkedJiraProjectForStart();

    $task = $organization->run(function () use ($jiraProject, $project): Task {
        $jiraTask = JiraTask::factory()->for($jiraProject)->create(['key' => 'WEB-1']);

        return Task::factory()->for($project)->fromJira($jiraTask)->create();
    });

    actingAs($owner)
        ->get(jiraStartUrl($organization, 'WEB-1'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('jira/start')
            ->where('issueKey', 'WEB-1')
            ->where('taskTitle', $task->title)
            ->where('projectName', $project->name)
            ->where('failure', null)
            ->where('callbackUrl', "chronos-app://start-task?org={$organization->slug}&task={$task->id}"));
});

test('the start link uses the configured desktop start address', function (): void {
    config(['services.chronos_app.start_uri' => 'custom://start-test']);

    ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'jiraProject' => $jiraProject] = organizationWithLinkedJiraProjectForStart();

    $task = $organization->run(fn(): Task => Task::factory()->for($project)->fromJira(JiraTask::factory()->for($jiraProject)->create(['key' => 'WEB-1']))->create());

    actingAs($owner)
        ->get(jiraStartUrl($organization, 'WEB-1'))
        ->assertInertia(fn(Assert $page) => $page->where('callbackUrl', "custom://start-test?org={$organization->slug}&task={$task->id}"));
});

test('a signed out visitor signs in and lands back on the start link', function (): void {
    ['owner' => $owner, 'organization' => $organization] = organizationWithLinkedJiraProjectForStart();

    get(jiraStartUrl($organization, 'WEB-1'))->assertRedirect(route('login'));

    post(route('login.store'), ['email' => $owner->email, 'password' => 'password'])
        ->assertRedirect(jiraStartUrl($organization, 'WEB-1'));
});

test('a malformed key offers nothing and never asks Jira', function (string $key): void {
    Http::preventStrayRequests();

    ['owner' => $owner, 'organization' => $organization] = organizationWithLinkedJiraProjectForStart();

    actingAs($owner)
        ->get("/{$organization->slug}/jira/start/{$key}")
        ->assertNotFound()
        ->assertInertia(fn(Assert $page) => $page->component('jira/start')->where('callbackUrl', null)->where('failure', 'not_found'));

    Http::assertNothingSent();
})->with([
    'lowercase'      => 'web-1',
    'no number'      => 'WEB-',
    'no project'     => 'WEB',
    'number first'   => '1-WEB',
    'jql injection'  => 'WEB-1%20OR%20project%3DX',
    'query smuggled' => 'WEB-1%26x%3D1',
]);

test('the start link creates the task of a synced issue that has none yet, and only that one', function (): void {
    Http::preventStrayRequests();

    ['owner' => $owner, 'organization' => $organization, 'jiraProject' => $jiraProject] = organizationWithLinkedJiraProjectForStart();

    $organization->run(function () use ($jiraProject): void {
        JiraTask::factory()->for($jiraProject)->create(['key' => 'WEB-7']);
        JiraTask::factory()->for($jiraProject)->create(['key' => 'WEB-8']);
    });

    $response = actingAs($owner)->get(jiraStartUrl($organization, 'WEB-7'));

    $taskId = $organization->run(fn() => Task::query()->where('jira_issue_key', 'WEB-7')->value('id'));

    expect($taskId)->not->toBeNull();

    $response->assertOk()->assertInertia(fn(Assert $page) => $page
        ->where('callbackUrl', "chronos-app://start-task?org={$organization->slug}&task={$taskId}"));

    $organization->run(fn() => expect(Task::query()->where('jira_issue_key', 'WEB-8')->exists())->toBeFalse());
});

test('two clicks on a new issue create one task', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'jiraProject' => $jiraProject] = organizationWithLinkedJiraProjectForStart();

    $organization->run(fn() => JiraTask::factory()->for($jiraProject)->create(['key' => 'WEB-7']));

    actingAs($owner)->get(jiraStartUrl($organization, 'WEB-7'))->assertOk();
    actingAs($owner)->get(jiraStartUrl($organization, 'WEB-7'))->assertOk();

    $organization->run(fn() => expect(Task::query()->where('jira_issue_key', 'WEB-7')->count())->toBe(1));
});

test('the start link fetches an issue Chronos has not synced and keeps every other synced issue', function (): void {
    fakeJiraIssueLookup([jiraIssuePayload('90003', 'WEB-3', 'Brand new issue', '10001')]);

    ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'jiraProject' => $jiraProject] = organizationWithLinkedJiraProjectForStart();

    $existingTaskId = $organization->run(function () use ($jiraProject, $project): int {
        $jiraTask = JiraTask::factory()->for($jiraProject)->create(['key' => 'WEB-1', 'jira_id' => '90001']);
        JiraTask::factory()->for($jiraProject)->create(['key' => 'WEB-2', 'jira_id' => '90002']);

        return Task::factory()->for($project)->fromJira($jiraTask)->create()->id;
    });

    $response = actingAs($owner)->get(jiraStartUrl($organization, 'WEB-3'));

    $task = $organization->run(fn() => Task::query()->where('jira_issue_key', 'WEB-3')->first());

    expect($task)->not->toBeNull()
        ->and($task->title)->toBe('Brand new issue')
        ->and($task->is_from_jira)->toBeTrue();

    $response->assertOk()->assertInertia(fn(Assert $page) => $page
        ->where('taskTitle', 'Brand new issue')
        ->where('failure', null)
        ->where('callbackUrl', "chronos-app://start-task?org={$organization->slug}&task={$task->id}"));

    $organization->run(function () use ($existingTaskId): void {
        expect(JiraTask::query()->orderBy('key')->pluck('key')->all())->toBe(['WEB-1', 'WEB-2', 'WEB-3'])
            ->and(Task::query()->find($existingTaskId)?->jira_task_id)->not->toBeNull()
            ->and(Task::query()->where('jira_issue_key', 'WEB-2')->exists())->toBeFalse();
    });

    Http::assertSent(fn(Request $request) => str_contains($request->url(), '/search/jql') && $request['jql'] === 'key = WEB-3');
});

test('the start link says why it offers nothing for an issue the member cannot track', function (string $scenario, string $failure, int $status): void {
    // Only an issue Chronos never synced is asked from Jira.
    $scenario === 'unknown' ? fakeJiraIssueLookup([]) : Http::preventStrayRequests();

    ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'jiraProject' => $jiraProject] = organizationWithLinkedJiraProjectForStart();

    $organization->run(function () use ($scenario, $jiraProject, $project, $owner): void {
        match ($scenario) {
            'done'     => JiraTask::factory()->for($jiraProject)->completed()->create(['key' => 'WEB-1']),
            'epic'     => JiraTask::factory()->for($jiraProject)->epic()->create(['key' => 'WEB-1']),
            'unlinked' => JiraTask::factory()->for(JiraProject::factory()->for($jiraProject->jiraConnection))->create(['key' => 'WEB-1']),
            'archived' => (function () use ($project, $jiraProject): void {
                Task::factory()->for($project)->fromJira(JiraTask::factory()->for($jiraProject)->create(['key' => 'WEB-1']))->create();
                $project->archive();
            })(),
            'not member' => (function () use ($project, $owner, $jiraProject): void {
                DB::table('project_user')->where('project_id', $project->id)->where('user_id', $owner->id)->delete();
                JiraTask::factory()->for($jiraProject)->create(['key' => 'WEB-1']);
            })(),
            default => null,
        };
    });

    actingAs($owner)
        ->get(jiraStartUrl($organization, 'WEB-1'))
        ->assertStatus($status)
        ->assertInertia(fn(Assert $page) => $page
            ->component('jira/start')
            ->where('callbackUrl', null)
            ->where('taskTitle', null)
            ->where('failure', $failure));

    if ($scenario !== 'unknown') {
        Http::assertNothingSent();
    }
})->with([
    'issue unknown to Chronos and Jira' => ['unknown', 'not_found', 404],
    'done issue'                        => ['done', 'not_found', 404],
    'epic'                              => ['epic', 'not_found', 404],
    'issue of an unlinked Jira project' => ['unlinked', 'not_found', 404],
    'archived Chronos project'          => ['archived', 'not_found', 404],
    'project the member is not in'      => ['not member', 'not_member', 403],
]);

test('a key Jira has no issue for, or one the connection cannot see, offers nothing without saying Jira is down', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        'api.atlassian.com/*/field'       => Http::response([]),
        'api.atlassian.com/*/search/jql*' => Http::response([
            'errorMessages' => ["An issue with key 'WEB-404' does not exist or you do not have permission to see it."],
            'errors'        => [],
        ], 400),
    ]);
    Log::spy();

    ['owner' => $owner, 'organization' => $organization] = organizationWithLinkedJiraProjectForStart();

    actingAs($owner)
        ->get(jiraStartUrl($organization, 'WEB-404'))
        ->assertNotFound()
        ->assertInertia(fn(Assert $page) => $page->where('callbackUrl', null)->where('failure', 'not_found'));

    Log::shouldNotHaveReceived('warning');
});

test('the start link creates nothing for a fetched issue that is done, an epic, or in an unlinked Jira project', function (string $scenario): void {
    $payload = jiraIssuePayload('90003', 'WEB-3', 'Not trackable', $scenario === 'unlinked' ? '10002' : '10001');

    if ($scenario === 'done') {
        $payload['fields']['status']                   = ['name' => 'Done', 'statusCategory' => ['key' => 'done']];
        $payload['fields']['statuscategorychangedate'] = now()->toIso8601String();
    }

    if ($scenario === 'epic') {
        $payload['fields']['issuetype'] = ['name' => 'Epic', 'hierarchyLevel' => 1];
    }

    fakeJiraIssueLookup([$payload]);

    ['owner' => $owner, 'organization' => $organization] = organizationWithLinkedJiraProjectForStart();

    actingAs($owner)
        ->get(jiraStartUrl($organization, 'WEB-3'))
        ->assertNotFound()
        ->assertInertia(fn(Assert $page) => $page->where('callbackUrl', null)->where('failure', 'not_found'));

    $organization->run(fn() => expect(Task::query()->where('jira_issue_key', 'WEB-3')->exists())->toBeFalse());
})->with(['done' => 'done', 'epic' => 'epic', 'unlinked project' => 'unlinked']);

test('the start link says so when Jira cannot be reached', function (): void {
    Http::preventStrayRequests();
    Http::fake(['api.atlassian.com/*' => Http::response(status: 500)]);

    ['owner' => $owner, 'organization' => $organization] = organizationWithLinkedJiraProjectForStart();

    actingAs($owner)
        ->get(jiraStartUrl($organization, 'WEB-3'))
        ->assertServiceUnavailable()
        ->assertInertia(fn(Assert $page) => $page->where('callbackUrl', null)->where('failure', 'jira_unavailable'));
});

test('the start link says Jira cannot be reached when the organization has no Jira connection', function (): void {
    Http::preventStrayRequests();

    ['owner' => $owner, 'organization' => $organization] = organizationWithLinkedJiraProjectForStart();

    $organization->run(fn() => JiraConnection::query()->delete());

    actingAs($owner)
        ->get(jiraStartUrl($organization, 'WEB-3'))
        ->assertServiceUnavailable()
        ->assertInertia(fn(Assert $page) => $page->where('failure', 'jira_unavailable'));
});

test('a rate limited Jira fails the click at once instead of waiting', function (): void {
    Sleep::fake();
    Http::preventStrayRequests();
    Http::fake(['api.atlassian.com/*' => Http::response(status: 429, headers: ['Retry-After' => '30'])]);

    ['owner' => $owner, 'organization' => $organization] = organizationWithLinkedJiraProjectForStart();

    actingAs($owner)
        ->get(jiraStartUrl($organization, 'WEB-3'))
        ->assertServiceUnavailable()
        ->assertInertia(fn(Assert $page) => $page->where('failure', 'jira_unavailable'));

    Sleep::assertNeverSlept();
    Http::assertSentCount(1);
});
