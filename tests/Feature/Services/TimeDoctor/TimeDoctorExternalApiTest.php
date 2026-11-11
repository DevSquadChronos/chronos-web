<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\OrganizationApiKey;
use App\Models\TimeDoctorConnection;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    config(['queue.connections.redis-long-timeout' => ['driver' => 'sync']]);

    Notification::fake();
    Mail::fake();
    $this->travelTo('2026-11-10 12:00:00');
});

const API_IMPORT_START = '2026-08-01';
const API_WINDOW       = ['from' => '2026-10-20T00:00:00Z', 'to' => '2026-11-10T12:00:00Z'];

/**
 * Company `co1` as Time Doctor serves it. The import (from API_IMPORT_START) reads worklogs in 7-day windows per user,
 * so each row is only returned for the window it falls in: 2026-08-15 holds the August row, 2026-10-31 the November ones.
 */
function fakeApiCompany(): void
{
    Http::fake([
        'td.test/api/1.0/login*' => Http::response(['data' => ['token' => 'fresh-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
        'td.test/api/1.0/users*' => Http::response(['data' => [
            ['id' => 'u1', 'email' => 'ana@example.com', 'name' => 'Ana Silva', 'active' => true, 'deletedAt' => null],
            ['id' => 'u2', 'email' => 'bob@example.com', 'name' => 'Bob', 'active' => false, 'deletedAt' => null],
            ['id' => 'u3', 'email' => 'cid@example.com', 'name' => 'Cid', 'active' => true, 'deletedAt' => '2026-10-01T00:00:00Z'],
            ['id' => 'u4', 'email' => null, 'name' => 'Ghost', 'active' => true, 'deletedAt' => null],
        ]]),
        'td.test/api/1.0/projects*' => fn(Request $request) => Http::response(['data' => str_contains($request->url(), 'deleted=true')
            ? [['id' => 'p2', 'name' => 'Old Intranet', 'slug' => 'slug-p2', 'archived' => true]]
            : [['id' => 'p1', 'name' => ' Marketing Site ', 'slug' => 'slug-p1', 'archived' => false]]]),
        'td.test/api/1.0/tasks*' => Http::response(['data' => [
            ['id' => 't1', 'project' => ['id' => 'p1'], 'name' => '[Dev] Login page', 'status' => 'active', 'active' => true, 'deletedAt' => null, 'modifiedAt' => '2020-01-01T00:00:00Z'],
            ['id' => 't2', 'project' => ['id' => 'p2'], 'name' => 'Legacy cleanup', 'status' => 'active', 'active' => true, 'deletedAt' => null, 'modifiedAt' => '2020-01-01T00:00:00Z'],
            ['id' => 't3', 'project' => null, 'name' => 'Orphan', 'status' => 'active', 'active' => true, 'deletedAt' => null, 'modifiedAt' => '2020-01-01T00:00:00Z'],
        ]]),
        'td.test/api/1.0/activity/worklog?company=co1&user=u1&from=2026-08-15*' => Http::response(['data' => [[
            ['userId' => 'u1', 'start' => '2026-08-20T09:00:00Z', 'time' => 3600, 'mode' => 'computer', 'projectId' => 'p1', 'taskId' => 't1'],
        ]]]),
        'td.test/api/1.0/activity/worklog?company=co1&user=u1&from=2026-10-31*' => Http::response(['data' => [[
            ['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 21600, 'mode' => 'computer', 'projectId' => 'p1', 'taskId' => 't1'],
            ['userId' => 'u1', 'start' => '2026-11-04T13:00:00Z', 'time' => 1800, 'mode' => 'manual', 'projectId' => 'p1', 'reason' => 'Forgot to start the timer'],
            ['userId' => 'u1', 'start' => '2026-11-05T09:00:00Z', 'time' => 900, 'mode' => 'computer'],
            ['userId' => 'u1', 'start' => '2026-11-06T09:00:00Z', 'time' => 0, 'mode' => 'computer', 'projectId' => 'p1'],
        ]]]),
        'td.test/api/1.0/activity/worklog?company=co1&user=u2&from=2026-10-31*' => Http::response(['data' => [[
            ['userId' => 'u2', 'start' => '2026-11-02T10:00:00Z', 'time' => 3600, 'mode' => 'computer', 'projectId' => 'p2', 'taskId' => 't2'],
        ]]]),
        'td.test/api/1.0/activity/worklog*' => Http::response(['data' => [[]]]),
    ]);
}

function apiKeyFor(Organization $organization, User $owner): string
{
    $key = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    return $key;
}

/** @return array{0: Organization, 1: User, 2: TimeDoctorConnection, 3: string} */
function importForApi(): array
{
    [$organization, $owner, $connection] = test()->connectedTimeDoctorOrganization();
    fakeApiCompany();
    test()->runTimeDoctorImport($organization, $owner, API_IMPORT_START);

    return [$organization, $owner, $connection, apiKeyFor($organization, $owner)];
}

/** @return array<string, mixed> every read endpoint's data, keyed by endpoint */
function apiSnapshot(string $key): array
{
    $get = fn(string $route, array $query = []) => test()->withToken($key)->getJson(route($route, $query))->assertOk()->json('data');

    $projects = $get('api.external.projects.index');
    $members  = [];

    foreach ($projects as $project) {
        $members[$project['id']] = $get('api.external.projects.members.index', ['projectId' => $project['id']]);
    }

    return [
        'users'    => $get('api.external.users.index'),
        'projects' => $projects,
        'members'  => $members,
        'tasks'    => $get('api.external.tasks.index'),
        'entries'  => $get('api.external.time-entries.index', API_WINDOW),
    ];
}

function apiGet(string $key, string $route, array $query = []): Illuminate\Testing\TestResponse
{
    return test()->withToken($key)->getJson(route($route, $query));
}

test('imported users are readable with deactivated ones flagged', function (): void {
    [, $owner, , $key] = importForApi();

    $users = collect(apiGet($key, 'api.external.users.index')->assertOk()->json('data'))->keyBy('email');

    expect($users->keys()->sort()->values()->all())->toBe(collect(['ana@example.com', 'bob@example.com', 'cid@example.com', $owner->email])->sort()->values()->all())
        ->and($users['ana@example.com']['name'])->toBe('Ana Silva')
        ->and($users['ana@example.com']['active'])->toBeTrue()
        ->and($users['ana@example.com']['deactivated_at'])->toBeNull()
        ->and($users['bob@example.com']['name'])->toBe('Bob')
        ->and($users['bob@example.com']['active'])->toBeFalse()
        ->and($users['bob@example.com']['deactivated_at'])->toBe('2026-11-10T12:00:00.000Z')
        ->and($users['cid@example.com']['active'])->toBeFalse()
        ->and($users['cid@example.com']['deactivated_at'])->toBe('2026-11-10T12:00:00.000Z')
        ->and($users[$owner->email]['active'])->toBeTrue();
});

test('imported projects are readable with archived ones and exact names', function (): void {
    [, , , $key] = importForApi();

    $all = apiGet($key, 'api.external.projects.index', ['include_archived' => 'true'])->assertOk()->json('data');

    expect(array_column($all, 'name'))->toBe([' Marketing Site ', 'Old Intranet'])
        ->and(array_column($all, 'archived'))->toBe([false, true])
        ->and(apiGet($key, 'api.external.projects.index')->json('data'))->toBe($all)
        ->and(array_column(apiGet($key, 'api.external.projects.index', ['include_archived' => 'false'])->json('data'), 'name'))->toBe([' Marketing Site ']);
});

test('imported tasks are readable with project, exact title and a real updated_at', function (): void {
    [$organization, , , $key] = importForApi();

    $tasks   = collect(apiGet($key, 'api.external.tasks.index')->assertOk()->json('data'))->keyBy('name');
    $project = $organization->run(fn() => App\Models\Project::query()->where('time_doctor_id', 'p1')->firstOrFail());

    expect($tasks->keys()->sort()->values()->all())->toBe(['Legacy cleanup', '[Dev] Login page'])
        ->and($tasks['[Dev] Login page']['project_id'])->toBe($project->id)
        ->and($tasks['[Dev] Login page']['is_ad_hoc'])->toBeFalse()
        ->and($tasks['[Dev] Login page']['active'])->toBeTrue()
        ->and($tasks['[Dev] Login page']['updated_at'])->toBe('2026-11-10T12:00:00.000Z')
        ->and($tasks['Legacy cleanup']['active'])->toBeFalse()
        ->and($tasks['Legacy cleanup']['updated_at'])->not->toBeNull();

    apiGet($key, 'api.external.tasks.index', ['modified_since' => '2026-11-10T11:00:00Z'])->assertOk()->assertJsonCount(2, 'data');
    apiGet($key, 'api.external.tasks.index', ['modified_since' => '2026-11-10T13:00:00Z'])->assertOk()->assertJsonCount(0, 'data');
});

test('project members are derived from imported logged time', function (): void {
    [$organization, , , $key] = importForApi();

    $ids = $organization->run(fn() => App\Models\Project::query()->pluck('id', 'time_doctor_id'));

    $names = fn(int $projectId) => array_column(apiGet($key, 'api.external.projects.members.index', ['projectId' => $projectId])->assertOk()->json('data'), 'email');

    expect($names($ids['p1']))->toBe(['ana@example.com'])
        ->and($names($ids['p2']))->toBe(['bob@example.com']);
});

test('imported time entries are readable with user, project, task, UTC times and manual note', function (): void {
    [$organization, , , $key] = importForApi();

    $entries = apiGet($key, 'api.external.time-entries.index', API_WINDOW)->assertOk()->json('data');
    $p1      = $organization->run(fn() => App\Models\Project::query()->where('time_doctor_id', 'p1')->firstOrFail());
    $t1      = $organization->run(fn() => App\Models\Task::query()->where('time_doctor_id', 't1')->firstOrFail());

    expect($entries)->toHaveCount(4)
        ->and(array_column($entries, 'started_at'))->toBe([
            '2026-11-02T10:00:00.000Z',
            '2026-11-03T09:00:00.000Z',
            '2026-11-04T13:00:00.000Z',
            '2026-11-05T09:00:00.000Z',
        ]);

    [$bob, $tracked, $manual, $unlinked] = $entries;

    expect($tracked['user']['email'])->toBe('ana@example.com')
        ->and($tracked['project'])->toBe(['id' => $p1->id, 'name' => ' Marketing Site '])
        ->and($tracked['task']['id'])->toBe($t1->id)
        ->and($tracked['task']['name'])->toBe('[Dev] Login page')
        ->and($tracked['ended_at'])->toBe('2026-11-03T15:00:00.000Z')
        ->and($tracked['tracked_seconds'])->toBe(21600)
        ->and($tracked['captured_seconds'])->toBe(21600)
        ->and($tracked['mode'])->toBe('tracked')
        ->and($tracked['note'])->toBeNull()
        ->and($manual['mode'])->toBe('manual')
        ->and($manual['note'])->toBe('Forgot to start the timer')
        ->and($manual['manually_adjusted_at'])->not->toBeNull()
        ->and($unlinked['project'])->toBeNull()
        ->and($unlinked['task'])->toBeNull()
        ->and($bob['user']['email'])->toBe('bob@example.com');

    foreach ($entries as $entry) {
        expect($entry['updated_at'])->toBe('2026-11-10T12:00:00.000Z');
    }
});

test('history older than 45 days is read in sliced windows and a wider window is rejected', function (): void {
    [, , , $key] = importForApi();

    $early = apiGet($key, 'api.external.time-entries.index', ['from' => '2026-08-01T00:00:00Z', 'to' => '2026-09-15T00:00:00Z'])->assertOk()->json('data');
    $late  = apiGet($key, 'api.external.time-entries.index', ['from' => '2026-09-28T00:00:00Z', 'to' => '2026-11-11T00:00:00Z'])->assertOk()->json('data');

    expect($early)->toHaveCount(1)
        ->and($early[0]['started_at'])->toBe('2026-08-20T09:00:00.000Z')
        ->and($late)->toHaveCount(4)
        ->and(array_intersect(array_column($early, 'id'), array_column($late, 'id')))->toBeEmpty()
        ->and(count($early) + count($late))->toBe(5);

    apiGet($key, 'api.external.time-entries.index', ['from' => '2026-08-01T00:00:00Z', 'to' => '2026-11-11T00:00:00Z'])
        ->assertUnprocessable()->assertJsonValidationErrors('to');
});

test('importing twice leaves the API output identical and creates no duplicates', function (): void {
    [$organization, $owner, $connection, $key] = importForApi();

    $before = apiSnapshot($key);
    $count  = $organization->run(fn() => TimeEntry::query()->count());

    $organization->run(fn() => $connection->update(['email' => 'a@b.com', 'password' => 'secret', 'status' => 'connected', 'token' => null]));
    $this->travel(2)->hours();
    $this->runTimeDoctorImport($organization, $owner, API_IMPORT_START);

    expect(apiSnapshot($key))->toBe($before)
        ->and($organization->run(fn() => TimeEntry::query()->count()))->toBe($count)
        ->and($count)->toBe(5);
});

test('finishing keeps stored credentials and disconnecting keeps all data readable', function (): void {
    [$organization, $owner, $connection, $key] = importForApi();

    $connection = $organization->run(fn() => $connection->fresh());

    expect($connection->credentialsAreStored())->toBeTrue();

    $before = apiSnapshot($key);

    actingAs($owner)->delete(route('integrations.time-doctor.destroy', ['organization' => $organization->slug]))->assertRedirect();

    expect(apiSnapshot($key))->toBe($before)
        ->and($before['entries'])->toHaveCount(4);
});

describe('organization scope', function (): void {
    /**
     * Stubs for one company: its shared user (always u1), its own user (u2), one project with a task, and u2's single
     * worklog row in the 7-day window starting 2026-11-02 (the import starts on 2026-10-26).
     *
     * @return array<string, mixed>
     */
    function scopedCompanyStubs(string $companyId, string $ownUser, string $ownProject, bool $sharedActive, int $seconds): array
    {
        return [
            "td.test/api/1.0/users?company={$companyId}*" => Http::response(['data' => [
                ['id' => 'u1', 'email' => 'shared@example.com', 'name' => 'Shared', 'active' => $sharedActive, 'deletedAt' => null],
                ['id' => 'u2', 'email' => "{$ownUser}@example.com", 'name' => $ownUser, 'active' => true, 'deletedAt' => null],
            ]]),
            "td.test/api/1.0/projects?company={$companyId}*" => fn(Request $request) => Http::response(['data' => str_contains($request->url(), 'deleted=true')
                ? []
                : [['id' => 'p1', 'name' => $ownProject, 'slug' => 'slug-p1', 'archived' => false]]]),
            "td.test/api/1.0/tasks?company={$companyId}*" => Http::response(['data' => [
                ['id' => 't1', 'project' => ['id' => 'p1'], 'name' => "{$ownProject} task", 'status' => 'active', 'active' => true, 'deletedAt' => null, 'modifiedAt' => '2020-01-01T00:00:00Z'],
            ]]),
            "td.test/api/1.0/activity/worklog?company={$companyId}&user=u2&from=2026-11-02*" => Http::response(['data' => [[
                ['userId' => 'u2', 'start' => '2026-11-03T09:00:00Z', 'time' => $seconds, 'mode' => 'computer', 'projectId' => 'p1', 'taskId' => 't1'],
            ]]]),
        ];
    }

    test('each organization key sees only its own imported data', function (): void {
        [$orgA, $ownerA] = $this->connectedTimeDoctorOrganization('coA');
        [$orgB, $ownerB] = $this->connectedTimeDoctorOrganization('coB');

        Http::fake([
            'td.test/api/1.0/login*' => Http::response(['data' => ['token' => 'fresh-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
            ...scopedCompanyStubs('coA', 'alice', 'Alpha', true, 3600),
            ...scopedCompanyStubs('coB', 'bruno', 'Beta', false, 7200),
            'td.test/api/1.0/activity/worklog*' => Http::response(['data' => [[]]]),
        ]);

        $this->runTimeDoctorImport($orgA, $ownerA, '2026-10-26');
        $this->runTimeDoctorImport($orgB, $ownerB, '2026-10-26');

        $keyA = apiKeyFor($orgA, $ownerA);
        $keyB = apiKeyFor($orgB, $ownerB);
        $a    = apiSnapshot($keyA);
        $b    = apiSnapshot($keyB);

        $emails = fn(array $snapshot) => collect($snapshot['users'])->pluck('email')->sort()->values()->all();

        expect($emails($a))->toBe(collect(['alice@example.com', 'shared@example.com', $ownerA->email])->sort()->values()->all())
            ->and($emails($b))->toBe(collect(['bruno@example.com', 'shared@example.com', $ownerB->email])->sort()->values()->all())
            ->and(collect($a['users'])->firstWhere('email', 'shared@example.com')['active'])->toBeTrue()
            ->and(collect($b['users'])->firstWhere('email', 'shared@example.com')['active'])->toBeFalse()
            ->and(array_column($a['projects'], 'name'))->toBe(['Alpha'])
            ->and(array_column($b['projects'], 'name'))->toBe(['Beta'])
            ->and(array_column($a['tasks'], 'name'))->toBe(['Alpha task'])
            ->and(array_column($b['tasks'], 'name'))->toBe(['Beta task'])
            ->and($a['entries'])->toHaveCount(1)
            ->and($a['entries'][0]['tracked_seconds'])->toBe(3600)
            ->and($a['entries'][0]['user']['email'])->toBe('alice@example.com')
            ->and($b['entries'])->toHaveCount(1)
            ->and($b['entries'][0]['tracked_seconds'])->toBe(7200)
            ->and($b['entries'][0]['user']['email'])->toBe('bruno@example.com');

        $projectB = $b['projects'][0]['id'];
        $projectA = $a['projects'][0]['id'];

        expect(array_column($a['members'][$projectA], 'email'))->toBe(['alice@example.com'])
            ->and(array_column($b['members'][$projectB], 'email'))->toBe(['bruno@example.com'])
            ->and($projectA)->not->toBe($projectB);

        apiGet($keyA, 'api.external.projects.members.index', ['projectId' => $projectB])->assertNotFound();
        apiGet($keyB, 'api.external.projects.members.index', ['projectId' => $projectA])->assertNotFound();

        expect($orgA->run(fn() => TimeEntry::query()->count()))->toBe(1)
            ->and($orgB->run(fn() => TimeEntry::query()->count()))->toBe(1)
            ->and(DB::table('time_entries')->where('organization_id', $orgA->id)->count() + DB::table('time_entries')->where('organization_id', $orgB->id)->count())
            ->toBe(DB::table('time_entries')->count());
    });
});
