<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\SigningKey;
use App\Models\Task;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Laravel\Socialite\Facades\Socialite;
use Mockery\MockInterface;

use function Pest\Laravel\actingAs;

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->afterEach(function () {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
    })
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

function mockGoogleUser(
    string $id,
    string $email,
    string $name,
    ?bool $emailVerified = true,
    ?string $avatar = 'https://lh3.googleusercontent.com/a/avatar-url',
): void {
    Socialite::shouldReceive('driver')
        ->with('google')
        ->andReturnSelf();

    Socialite::shouldReceive('redirectUrl')->andReturnSelf();

    Socialite::shouldReceive('user')->andReturn(
        Mockery::mock(SocialiteUserContract::class, function (MockInterface $mock) use ($id, $email, $name, $emailVerified, $avatar) {
            $mock->shouldReceive('getId')->andReturn($id);
            $mock->shouldReceive('getEmail')->andReturn($email);
            $mock->shouldReceive('getName')->andReturn($name);
            $mock->shouldReceive('getAvatar')->andReturn($avatar);

            if ($emailVerified !== null) {
                $mock->user = ['email_verified' => $emailVerified];
            }
        })
    );
}

/** @return array<string, string> */
function tokenHeaderFor(User $user): array
{
    app('auth')->forgetGuards();

    return ['Authorization' => 'Bearer ' . $user->createToken('test')->plainTextToken];
}

/** @param array<string, mixed> $attributes */
function teamLead(array $attributes = []): User
{
    return User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create($attributes);
}

function leadEveryProject(User $lead, ?Organization $organization = null): void
{
    $organization ??= $lead->currentOrganization;

    $organization->run(function () use ($organization, $lead): void {
        $team = Project::query()->where('name', 'Whole team')->first() ?? Project::factory()->create(['name' => 'Whole team']);

        $rows = [
            ...Project::query()->pluck('id')->map(fn(int $projectId) => [$projectId, $lead->id]),
            ...$organization->users()->pluck('users.id')->map(fn(int $userId) => [$team->id, $userId]),
        ];

        DB::table('project_user')->insertOrIgnore(array_map(fn(array $row) => [
            'organization_id' => $organization->id,
            'project_id'      => $row[0],
            'user_id'         => $row[1],
            'created_at'      => now(),
            'updated_at'      => now(),
        ], $rows));
    });
}

function activeMemberOf(Organization $organization, string $role = DefaultOrganizationRoles::MEMBER): User
{
    $user = User::factory()->create();

    $organization->users()->attach($user, ['role_id' => $organization->roleIdFor($role)]);

    return $user;
}

function taskReachableBy(Organization $organization, User $member): int
{
    return $organization->run(function () use ($member): int {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return Task::factory()->create(['project_id' => $project->id])->id;
    });
}

function seedPermissions(): void
{
    foreach (App\Enums\Can::cases() as $permission) {
        App\Models\Permission::factory()->create(['name' => $permission->value]);
    }
}

/**
 * @param  Closure():mixed  $callback
 * @return array<int, string>
 */
function capturedQueries(Closure $callback): array
{
    $queries = [];

    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $callback();

    return $queries;
}

/** @param  array<int, string>  $queries */
function queriesTouching(array $queries, string $table): int
{
    return count(array_filter(
        $queries,
        fn(string $sql): bool => str_contains($sql, $table)
    ));
}

function attachToProject(Organization $organization, Project $project, User $member): void
{
    $organization->run(function () use ($organization, $project, $member): void {
        DB::table('project_user')->insert([
            'organization_id' => $organization->id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    });
}

/** @param array<string, mixed> $query */
function editTimeUrl(Organization | string $organization, array $query = []): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return route('time.edit', ['organization' => $slug, ...$query]);
}

function editTimeProjectFor(Organization $organization, User $member, string $name = 'Notion: DevSquad'): Project
{
    return $organization->run(function () use ($organization, $member, $name): Project {
        $project = Project::factory()->create(['name' => $name]);

        DB::table('project_user')->insert([
            'organization_id' => $organization->id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $project;
    });
}

function editTimeTaskFor(Project $project, string $title = 'Planning'): Task
{
    return Task::query()->where('project_id', $project->id)->where('title', $title)->first()
        ?? Task::factory()->create(['project_id' => $project->id, 'title' => $title]);
}

function editTimeEntryFor(
    Organization $organization,
    User $member,
    Project $project,
    string $startedAt,
    ?string $endedAt,
    ?Task $task = null,
): TimeEntry {
    return $organization->run(function () use ($member, $project, $startedAt, $endedAt, $task): TimeEntry {
        $started = CarbonImmutable::parse($startedAt);
        $ended   = $endedAt === null ? null : CarbonImmutable::parse($endedAt);
        $seconds = $ended instanceof CarbonImmutable ? (int) $started->diffInSeconds($ended) : 0;

        return TimeEntry::factory()->create([
            'project_id'       => $project->id,
            'task_id'          => $task?->id,
            'user_id'          => $member->id,
            'started_at'       => $started,
            'ended_at'         => $ended,
            'captured_seconds' => $seconds,
            'tracked_seconds'  => $seconds,
        ]);
    });
}

function timeEntryUpdateUrl(Organization $organization, TimeEntry | int $entry): string
{
    return route('time.entries.update', [
        'organization' => $organization->slug,
        'timeEntry'    => $entry instanceof TimeEntry ? $entry->id : $entry,
    ]);
}

/** @return array<string, mixed> */
function timeEntryUpdatePayload(Project $project, TimeEntry $entry, array $overrides = []): array
{
    return [
        'date'       => '2026-09-15',
        'started_at' => '2026-09-15T09:00:00.000Z',
        'ended_at'   => '2026-09-15T10:00:00.000Z',
        'project_id' => $project->id,
        'task_id'    => array_key_exists('task_id', $overrides) ? null : editTimeTaskFor($project)->id,
        'reason'     => 'The tracker kept running through lunch',
        'version'    => $entry->updated_at->toIso8601ZuluString('millisecond'),
        ...$overrides,
    ];
}

function timeEntryStoreUrl(Organization $organization): string
{
    return route('time.entries.store', ['organization' => $organization->slug]);
}

/** @param array<string, mixed> $query */
function screencastsUrl(Organization | string $organization, array $query = []): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return route('screencasts.index', ['organization' => $slug, ...$query]);
}

/** @param array<string, mixed> $query */
function userDashboardUrl(Organization $organization, array $query = []): string
{
    return route('dashboard.index', ['organization' => $organization->slug, ...$query]);
}

/** @param array<string, mixed> $query */
function userDashboardExportUrl(Organization $organization, array $query = []): string
{
    return route('dashboard.export', ['organization' => $organization->slug, ...$query]);
}

/** @param array<string, mixed> $query */
function teamDashboardUrl(Organization $organization, array $query = []): string
{
    return route('dashboard.team', ['organization' => $organization->slug, ...$query]);
}

/** @param array<string, mixed> $query */
function teamDashboardExportUrl(Organization $organization, array $query = []): string
{
    return route('dashboard.team.export', ['organization' => $organization->slug, ...$query]);
}

/** @param array<string, mixed> $query */
function adminDashboardUrl(Organization $organization, array $query = []): string
{
    return route('dashboard.admin', ['organization' => $organization->slug, ...$query]);
}

function overrideOrganizationPermission(Organization $organization, User $user, OrganizationPermission $permission, bool $granted): void
{
    $permissions = $user->organizationRole($organization)->rolePermissions();

    if ($granted) {
        $permissions->firstOrCreate(['permission' => $permission->value]);
    } else {
        $permissions->where('permission', $permission->value)->delete();
    }

    $user->refreshOrganizationPermissions($organization);
}

/** @param array<string, mixed> $attributes */
function userDashboardEntry(Organization $organization, User $user, CarbonInterface $startedAt, int $seconds, array $attributes = []): TimeEntry
{
    return $organization->run(function () use ($user, $startedAt, $seconds, $attributes): TimeEntry {
        $started = CarbonImmutable::instance($startedAt)->utc();

        return TimeEntry::factory()->create([
            'user_id'          => $user->id,
            'started_at'       => $started,
            'ended_at'         => $started->addSeconds($seconds),
            'captured_seconds' => $seconds,
            'tracked_seconds'  => $seconds,
            ...$attributes,
        ]);
    });
}

/**
 * @param array<string, mixed> $query
 *
 * @return array<string, mixed>
 */
function userDashboardSlot(User $user, string $slot, array $query = [], ?Organization $organization = null): array
{
    $url = userDashboardUrl($organization ?? $user->currentOrganization, $query);

    $page = actingAs($user)->get($url)->assertOk()->viewData('page');

    /** @var array<string, mixed> $payload */
    $payload = actingAs($user)
        ->withHeaders([
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard/user',
            'X-Inertia-Partial-Data'      => $slot,
        ])
        ->get($url)
        ->assertOk()
        ->viewData('page')['props'][$slot];

    return $payload;
}

/**
 * @param array<string, mixed> $query
 *
 * @return array<string, mixed>
 */
function teamDashboardSlot(User $viewer, string $slot, array $query = [], ?Organization $organization = null): array
{
    $url = teamDashboardUrl($organization ?? $viewer->currentOrganization, $query);

    $page = actingAs($viewer)->get($url)->assertOk()->viewData('page');

    /** @var array<string, mixed> $payload */
    $payload = actingAs($viewer)
        ->get($url, [
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard/team',
            'X-Inertia-Partial-Data'      => $slot,
        ])
        ->assertOk()
        ->viewData('page')['props'][$slot];

    return $payload;
}

function screencastsDestroyUrl(Organization | string $organization): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return route('screencasts.destroy', ['organization' => $slug]);
}

/** @return array<string, mixed> */
function timeEntryStorePayload(Project $project, array $overrides = []): array
{
    return [
        'date'       => '2026-09-15',
        'started_at' => '2026-09-15T13:00:00.000Z',
        'ended_at'   => '2026-09-15T14:30:00.000Z',
        'project_id' => $project->id,
        'task_id'    => array_key_exists('task_id', $overrides) ? null : editTimeTaskFor($project)->id,
        'reason'     => 'Tracker was closed during the client call',
        ...$overrides,
    ];
}

function jsonBodyDigest(string $rawBody): string
{
    return hash('sha256', $rawBody);
}

/** @param array<string, string|int> $fields */
function screenshotBodyDigest(array $fields, string $imageBytes): string
{
    ksort($fields);

    $lines = [];

    foreach ($fields as $name => $value) {
        $lines[] = "{$name}={$value}";
    }

    $lines[] = 'image_sha256=' . hash('sha256', $imageBytes);

    return hash('sha256', implode("\n", $lines));
}

/** @return array{X-Signature: string, X-Signature-Key-Id: string} */
function signatureHeaders(SigningKey $key, string $method, string $path, string $bodyDigest): array
{
    $signed = implode("\n", ['v1', $method, $path, $bodyDigest]);

    return [
        'X-Signature'        => 'v1=' . hash_hmac('sha256', $signed, (string) base64_decode($key->key, true)),
        'X-Signature-Key-Id' => $key->key_id,
    ];
}

/**
 * @param  array<string, string>  $headers
 * @return TestResponse<Symfony\Component\HttpFoundation\Response>
 */
function sendRawJson(string $method, string $uri, string $rawBody, array $headers = []): TestResponse
{
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];

    foreach ($headers as $name => $value) {
        $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
    }

    return test()->call($method, $uri, [], [], [], $server, $rawBody);
}

/** Test setup for Time Doctor import tests: sync queue, no stray HTTP. */
function setUpTimeDoctorImport(): void
{
    config([
        'services.time_doctor.base_url'        => 'https://td.test',
        'queue.connections.redis-long-timeout' => ['driver' => 'sync'],
    ]);

    Http::preventStrayRequests();
    Notification::fake();
    Mail::fake();
}

/**
 * An owner with an organization connected to Time Doctor company `co1`.
 *
 * @return array{0: Organization, 1: User, 2: TimeDoctorConnection}
 */
function connectedTimeDoctorOrganization(string $companyId = 'co1'): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $connection   = $organization->run(fn() => TimeDoctorConnection::factory()->create([
        'company_id'           => $companyId,
        'connected_by_user_id' => $owner->id,
    ]));

    return [$organization, $owner, $connection];
}

/**
 * Fakes the Time Doctor API per company id. Each company: users, projects, tasks rows (single page) and
 * worklogs rows keyed by Time Doctor user id (each window gets the rows that start inside its from/to).
 * Like the real API, archived projects (`archived: true`) are returned only when `deleted=true` is requested.
 *
 * @param array<string, array{users?: list<array<string, mixed>>, projects?: list<array<string, mixed>>, tasks?: list<array<string, mixed>>, worklogs?: array<string, list<array<string, mixed>>>}> $companies
 */
function fakeTimeDoctorCompanies(array $companies): void
{
    Http::swap(new Illuminate\Http\Client\Factory());
    Http::preventStrayRequests();

    Http::fake(function (Illuminate\Http\Client\Request $request) use ($companies) {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        if ($path === '/api/1.0/login') {
            return Http::response(['data' => ['token' => 'fresh-token', 'expiresAt' => now()->addDay()->toIso8601String()]]);
        }

        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $company = $companies[$query['company'] ?? ''] ?? [];

        if ($path === '/api/1.0/activity/worklog') {
            $inWindow = array_values(array_filter(
                $company['worklogs'][$query['user'] ?? ''] ?? [],
                fn(array $row) => strtotime($row['start']) >= strtotime($query['from']) && strtotime($row['start']) < strtotime($query['to']),
            ));

            return Http::response(['data' => [$inWindow]]);
        }

        $wantsArchived = ($query['deleted'] ?? null) === 'true';

        $rows = match ($path) {
            '/api/1.0/users'    => $company['users'] ?? [],
            '/api/1.0/projects' => array_values(array_filter(
                $company['projects'] ?? [],
                fn(array $row) => (bool) ($row['archived'] ?? false) === $wantsArchived,
            )),
            '/api/1.0/tasks' => $company['tasks'] ?? [],
            default          => [],
        };

        return Http::response(['data' => $rows]);
    });
}

/**
 * @param array{users?: list<array<string, mixed>>, projects?: list<array<string, mixed>>, tasks?: list<array<string, mixed>>, worklogs?: array<string, list<array<string, mixed>>>} $company
 */
function fakeTimeDoctorCompany(array $company, string $companyId = 'co1'): void
{
    fakeTimeDoctorCompanies([$companyId => $company]);
}

/** @return array<string, mixed> */
function tdUserRow(string $id, ?string $email, string $name = 'Someone', bool $active = true, ?string $deletedAt = null): array
{
    return ['id' => $id, 'email' => $email, 'name' => $name, 'active' => $active, 'deletedAt' => $deletedAt];
}

/** @return array<string, mixed> */
function tdProjectRow(string $id, string $name, bool $archived = false): array
{
    return ['id' => $id, 'name' => $name, 'slug' => 'slug-' . $id, 'archived' => $archived];
}

/** @return array<string, mixed> */
function tdTaskRow(string $id, ?string $projectId, string $name, array $extra = []): array
{
    return ['id' => $id, 'project' => $projectId === null ? null : ['id' => $projectId], 'name' => $name, 'status' => 'active', 'active' => true, 'deletedAt' => null, 'modifiedAt' => '2020-01-01T00:00:00Z', ...$extra];
}

/**
 * @param array<string, mixed> $extra
 *
 * @return array<string, mixed>
 */
function tdWorklogRow(string $userId, string $start, int $seconds, array $extra = []): array
{
    return ['userId' => $userId, 'start' => $start, 'time' => $seconds, 'mode' => 'computer', ...$extra];
}

/** Starts an import in the organization; with the sync queue the whole run happens inline. */
function runTimeDoctorImport(Organization $organization, User $starter, ?string $startDate = null): TimeDoctorImport
{
    return $organization->run(function () use ($starter, $startDate): TimeDoctorImport {
        $import = resolve(App\Services\TimeDoctor\Actions\StartTimeDoctorImport::class)
            ->handle($starter, $startDate === null ? null : CarbonImmutable::parse($startDate));

        return $import->refresh();
    });
}
