<?php

declare(strict_types = 1);

use App\Actions\ActivitySummary\SummarizeOrganizationActivity;
use App\Actions\Alerts\EvaluateAlerts;
use App\Actions\Mcp\CreateMcpToken;
use App\Actions\TimeEntries\SnapshotTimeEntry;
use App\Actions\TimeEntries\UpdateTimeEntry;
use App\Enums\AlertRecipient;
use App\Enums\MeetingApp;
use App\Enums\OrganizationPermission;
use App\Enums\TimeEntryAdjustmentAction;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Alert;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\SigningKey;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\TrackingSession;
use App\Models\User;
use App\Notifications\WeeklyTeamSummary;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteTwoUser;
use Mockery\MockInterface;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;

use Tests\Concerns\InteractsWithTimeDoctor;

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
    ->beforeEach(function (): void {
        usePassportKeys();
        Http::preventStrayRequests();

        // With `pnpm dev` running, page renders would call the Vite SSR endpoint, which stray-request prevention blocks.
        config(['inertia.ssr.enabled' => false]);
    })
    ->afterEach(function (): void {
        if (tenancy()->initialized) {
            tenancy()->end();
        }
    })
    ->in('Feature');

pest()->use(InteractsWithTimeDoctor::class)->in('Feature/Services/TimeDoctor');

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
        Mockery::mock(SocialiteUserContract::class, function (MockInterface $mock) use ($id, $email, $name, $emailVerified, $avatar): void {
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

/**
 * Gives the user both a Google photo and an uploaded icon, so a surface that
 * shows the Google photo instead of the upload fails its test.
 */
function giveUploadedIcon(User $user): void
{
    config(['filesystems.default' => 'local']);
    Storage::fake('local');

    $user->forceFill([
        'avatar'      => 'https://lh3.googleusercontent.com/a/google-photo',
        'avatar_path' => 'avatars/' . $user->id . '/icon.webp',
    ])->save();
}

function expectUploadedIcon(?string $avatar): void
{
    expect($avatar)->toContain('avatars/')
        ->toContain('icon.webp')
        ->not->toContain('googleusercontent');
}

/** @param list<string> $approvedScopes */
function mockGoogleCalendarConsent(
    string $email,
    array $approvedScopes,
    ?string $refreshToken = 'refresh-token',
    string $token = 'access-token',
    int $expiresIn = 3599,
): void {
    Socialite::shouldReceive('driver')->with('google')->andReturnSelf();
    Socialite::shouldReceive('redirectUrl')->andReturnSelf();
    Socialite::shouldReceive('scopes')->andReturnSelf();
    Socialite::shouldReceive('with')->andReturnSelf();
    Socialite::shouldReceive('user')->andReturn(SocialiteTwoUser::fake([
        'email'          => $email,
        'token'          => $token,
        'refreshToken'   => $refreshToken,
        'expiresIn'      => $expiresIn,
        'approvedScopes' => $approvedScopes,
    ]));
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

function ownerCountOf(Organization $organization): int
{
    return OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('role_id', $organization->roleIdFor(DefaultOrganizationRoles::OWNER))
        ->count();
}

/** @return array{Organization, User, User} organization, approver (Manager), requester (Member) */
function approvalFixture(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    return [$organization, activeMemberOf($organization, DefaultOrganizationRoles::MANAGER), activeMemberOf($organization)];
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

function editTimeEdit(Organization $organization, TimeEntry $entry, User $actor, string $startedAt, string $endedAt): void
{
    $organization->run(fn() => app(UpdateTimeEntry::class)->handle($entry->refresh(), $actor, [
        'started_at'     => CarbonImmutable::parse($startedAt),
        'ended_at'       => CarbonImmutable::parse($endedAt),
        'project_id'     => $entry->project_id,
        'task_id'        => null,
        'new_task_title' => null,
        'reason'         => 'Correcting the tracker',
    ]));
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
function alertsUrl(Organization | string $organization, array $query = []): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return route('alerts.index', ['organization' => $slug, ...$query]);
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
function companyDashboardUrl(Organization $organization, array $query = []): string
{
    return route('dashboard.company', ['organization' => $organization->slug, ...$query]);
}

/**
 * @param array<string, mixed> $query
 *
 * @return array<string, mixed>
 */
function companyDashboardSlot(User $viewer, string $slot, array $query = [], ?Organization $organization = null): array
{
    $url = companyDashboardUrl($organization ?? $viewer->currentOrganization, $query);

    /** @var array<string, mixed> $payload */
    $payload = actingAs($viewer)
        ->get($url, [
            'X-Inertia'                   => 'true',
            'X-Inertia-Version'           => inertiaVersion(),
            'X-Inertia-Partial-Component' => 'dashboard/company',
            'X-Inertia-Partial-Data'      => $slot,
        ])
        ->assertOk()
        ->json('props.' . $slot);

    return $payload;
}

/**
 * Inserts one activity sample per timestamp in a single query. It skips the model events, so the late-sample summary refresh
 * does not run per row; summarize explicitly (see `summarizeActivityUntil`) when a test reads the summary tables.
 *
 * @param array<int, CarbonInterface> $capturedAts
 */
function insertActivities(TrackingSession $session, array $capturedAts, bool $active = false, ?MeetingApp $meetingApp = null, ?int $mouse = null, ?int $keyboard = null): void
{
    $now = now();

    DB::table('activities')->insert(array_map(fn(CarbonInterface $capturedAt): array => [
        'organization_id'           => $session->organization_id,
        'tracking_session_id'       => $session->id,
        'mouse_activity_percent'    => $mouse ?? ($active ? 60 : 0),
        'keyboard_activity_percent' => $keyboard ?? ($active ? 40 : 0),
        'keystrokes'                => 10,
        'mouse_movements'           => 20,
        'meeting_app'               => $meetingApp?->value,
        'captured_at'               => $capturedAt->copy()->utc()->format('Y-m-d H:i:s'),
        'created_at'                => $now,
        'updated_at'                => $now,
    ], $capturedAts));
}

/**
 * One timestamp per minute, `$count` of them, the first `$firstMinute` minutes after `$from`.
 *
 * @return array<int, CarbonImmutable>
 */
function activityMinutes(CarbonInterface $from, int $count, int $firstMinute = 0): array
{
    $start = CarbonImmutable::instance($from);

    return array_map(fn(int $index): CarbonImmutable => $start->addMinutes($firstMinute + $index), $count > 0 ? range(0, $count - 1) : []);
}

/**
 * Consecutive one-minute activity samples for a member, active or fully idle.
 */
function activitySamples(Organization $organization, User $member, CarbonInterface $from, int $minutes, bool $active = true, ?TrackingSession $session = null): TrackingSession
{
    return $organization->run(function () use ($member, $from, $minutes, $active, $session): TrackingSession {
        $session ??= TrackingSession::factory()->startedBy($member)->create();

        insertActivities($session, activityMinutes($from, $minutes), $active);

        return $session;
    });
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
 * The Inertia asset version the partial reloads must send. It only changes with the front-end build, so one lookup per process is enough.
 */
function inertiaVersion(): string
{
    static $version = null;

    return $version ??= (string) app(HandleInertiaRequests::class)->version(request());
}

/**
 * @param array<string, mixed> $query
 *
 * @return array<string, mixed>
 */
function userDashboardSlot(User $user, string $slot, array $query = [], ?Organization $organization = null): array
{
    $url = userDashboardUrl($organization ?? $user->currentOrganization, $query);

    /** @var array<string, mixed> $payload */
    $payload = actingAs($user)
        ->withHeaders([
            'X-Inertia-Version'           => inertiaVersion(),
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

    /** @var array<string, mixed> $payload */
    $payload = actingAs($viewer)
        ->get($url, [
            'X-Inertia-Version'           => inertiaVersion(),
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

/** @param array<string, mixed> $query */
function reportsUrl(Organization $organization, array $query = []): string
{
    return route('reports.index', ['organization' => $organization->slug, ...$query]);
}

/**
 * @param array<string, mixed> $query
 * @return array<string, mixed>
 */
function reportsProps(User $viewer, array $query = []): array
{
    return actingAs($viewer)->get(reportsUrl($viewer->currentOrganization, $query))->assertOk()->viewData('page')['props'];
}

/**
 * @param array<string, mixed> $props
 * @return array<int, string>
 */
function reportsOfferedPeople(array $props): array
{
    return array_map(fn(array $option) => $option['label'], $props['personOptions']['active']);
}

/** @return array{owner: User, organization: Organization, project: Project} */
function reportsOrganization(): array
{
    test()->travelTo(CarbonImmutable::parse('2026-10-29 15:00:00', 'UTC'));

    $owner        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Olivia Owner']);
    $organization = $owner->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create(['name' => 'Apollo']));

    return ['owner' => $owner, 'organization' => $organization, 'project' => $project];
}

function reportsMember(Organization $organization, string $name, string $role = DefaultOrganizationRoles::MEMBER): User
{
    $user = activeMemberOf($organization, $role);
    $user->update(['name' => $name]);

    return $user;
}

/** @return array{manager: User, organization: Organization, shared: Project, other: Project} */
function reportsManagerOrganization(): array
{
    ['owner' => $owner, 'organization' => $organization, 'project' => $shared] = reportsOrganization();

    $manager = reportsMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    $manager->update(['current_organization_id' => $organization->id]);

    $other = $organization->run(fn() => Project::factory()->create(['name' => 'Hidden']));

    $alice = reportsMember($organization, 'Alice Peer');
    $bob   = reportsMember($organization, 'Bob Stranger');

    attachToProject($organization, $shared, $manager);
    attachToProject($organization, $shared, $alice);
    attachToProject($organization, $other, $bob);

    return ['manager' => $manager, 'organization' => $organization, 'shared' => $shared, 'other' => $other];
}

/**
 * Loads one deferred prop of the Reports page.
 *
 * @param array<string, mixed> $query
 * @return array<string, mixed>
 */
function reportsSlot(User $viewer, string $slot, array $query = []): array
{
    $url = reportsUrl($viewer->currentOrganization, $query);

    /** @var array<string, mixed> $payload */
    $payload = actingAs($viewer)
        ->get($url, [
            'X-Inertia-Version'           => inertiaVersion(),
            'X-Inertia-Partial-Component' => 'reports/index',
            'X-Inertia-Partial-Data'      => $slot,
        ])
        ->assertOk()
        ->viewData('page')['props'][$slot];

    return $payload;
}

/**
 * A tracked entry of the given length, started on a day inside last week (the default report period).
 */
function manualTimeEntry(Organization $organization, User $user, Project $project, int $seconds, string $startedAt = '2026-10-21 09:00:00'): TimeEntry
{
    return userDashboardEntry($organization, $user, CarbonImmutable::parse($startedAt, 'UTC'), $seconds, ['project_id' => $project->id]);
}

/** @return array{started_at: string, ended_at: string, project_id: int, task_id: null} */
function manualTimeSnapshot(string $startedAt, string $endedAt, int $projectId): array
{
    return [
        'started_at' => CarbonImmutable::parse($startedAt, 'UTC')->toIso8601ZuluString('millisecond'),
        'ended_at'   => CarbonImmutable::parse($endedAt, 'UTC')->toIso8601ZuluString('millisecond'),
        'project_id' => $projectId,
        'task_id'    => null,
    ];
}

/** @param ?array<string, mixed> $changes */
function manualTimeAdjustment(
    Organization $organization,
    TimeEntry $entry,
    TimeEntryAdjustmentAction $action,
    ?array $changes = null,
    string $at = '2026-10-22 12:00:00',
    ?User $actor = null,
    string $reason = 'Forgot to start the tracker',
): TimeEntryAdjustment {
    return $organization->run(fn() => TimeEntryAdjustment::factory()->create([
        'time_entry_id' => $entry->id,
        'user_id'       => $actor->id ?? $entry->user_id,
        'action'        => $action,
        'reason'        => $reason,
        'changes'       => $changes,
        'created_at'    => CarbonImmutable::parse($at, 'UTC'),
    ]));
}

/** An entry added by hand, recorded the way CreateTimeEntry records it. */
function manualTimeAdded(Organization $organization, User $user, Project $project, int $seconds, string $startedAt = '2026-10-21 18:00:00'): TimeEntry
{
    $entry = manualTimeEntry($organization, $user, $project, $seconds, $startedAt);

    manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Created, [
        'before' => [],
        'after'  => manualTimeSnapshot($startedAt, CarbonImmutable::parse($startedAt, 'UTC')->addSeconds($seconds)->toDateTimeString(), $project->id),
    ]);

    return $entry;
}

function addedByHand(Organization $organization, TimeEntry $entry): TimeEntry
{
    manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Created, [
        'before' => [],
        'after'  => $organization->run(fn() => app(SnapshotTimeEntry::class)->handle($entry)),
    ]);

    return $entry;
}

/** @param array<string, mixed> $query */
function reportsManualTimeExportUrl(Organization $organization, string $export, array $query = []): string
{
    return route("reports.manual-time.{$export}-export", ['organization' => $organization->slug, ...$query]);
}

/** @return array<int, array<int, string|null>> */
function reportsCsvRows(TestResponse $response): array
{
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, $response->streamedContent());
    rewind($stream);

    $rows = [];

    while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
        $rows[] = $row;
    }

    fclose($stream);

    return $rows;
}

/** @param array<string, mixed> $attributes */
function reportsTrack(Organization $organization, User $user, Project $project, string $startedAt = '2026-10-21 10:00:00', int $seconds = 600, array $attributes = []): TimeEntry
{
    return userDashboardEntry($organization, $user, CarbonImmutable::parse($startedAt, 'UTC'), $seconds, ['project_id' => $project->id, ...$attributes]);
}

function reportsPto(Organization $organization, User $user, string $startedAt): TimeEntry
{
    return $organization->run(fn() => TimeEntry::factory()->pto()->create([
        'user_id'    => $user->id,
        'started_at' => CarbonImmutable::parse($startedAt, 'UTC'),
        'ended_at'   => CarbonImmutable::parse($startedAt, 'UTC')->addHours(8),
    ]));
}

/** @param array<string, mixed> $query */
function reportsHoursByProjectExportUrl(Organization $organization, array $query = []): string
{
    return route('reports.hours-by-project.export', ['organization' => $organization->slug, ...$query]);
}

/**
 * @param array<string, mixed> $query
 * @return ?array<string, mixed>
 */
function reportsHoursByProject(User $viewer, array $query = []): ?array
{
    $url = reportsUrl($viewer->currentOrganization, $query);

    return actingAs($viewer)
        ->get($url, [
            'X-Inertia-Version'           => inertiaVersion(),
            'X-Inertia-Partial-Component' => 'reports/index',
            'X-Inertia-Partial-Data'      => 'hoursByProject',
        ])
        ->assertOk()
        ->viewData('page')['props']['hoursByProject'] ?? null;
}

/**
 * @param array<string, mixed> $query
 * @return array<string, mixed>
 */
function reportsOverview(User $viewer, array $query = []): array
{
    $url = reportsUrl($viewer->currentOrganization, $query);

    /** @var array<string, mixed> $overview */
    $overview = actingAs($viewer)
        ->get($url, [
            'X-Inertia-Version'           => inertiaVersion(),
            'X-Inertia-Partial-Component' => 'reports/index',
            'X-Inertia-Partial-Data'      => 'overview',
        ])
        ->assertOk()
        ->viewData('page')['props']['overview'];

    return $overview;
}

/**
 * @param array<string, mixed> $overview
 * @return array<string, array<string, mixed>>
 */
function reportsOverviewPeople(array $overview): array
{
    return collect($overview['people'])->keyBy('name')->all();
}

function reportsSession(Organization $organization, User $user, Project $project): TrackingSession
{
    return $organization->run(fn() => TrackingSession::factory()->startedBy($user)->create([
        'task_id' => Task::factory()->create(['project_id' => $project->id])->id,
    ]));
}

function reportsSamples(Organization $organization, TrackingSession $session, string $capturedAt, int $mouse, int $keyboard = 0, int $count = 1): void
{
    $organization->run(fn() => insertActivities($session, activityMinutes(CarbonImmutable::parse($capturedAt, 'UTC'), $count), mouse: $mouse, keyboard: $keyboard));
}

/** Stores `$count` silent minutes flagged as a meeting, one per minute from `$firstMinute`. */
function reportsMeetingSamples(Organization $organization, TrackingSession $session, string $firstMinute, int $count): void
{
    $organization->run(fn() => insertActivities($session, activityMinutes(CarbonImmutable::parse($firstMinute, 'UTC'), $count), meetingApp: MeetingApp::Zoom));
}

/** @param array<string, mixed> $query */
function reportsExportUrl(Organization $organization, string $export, array $query = []): string
{
    return route('reports.export', ['organization' => $organization->slug, 'export' => $export, ...$query]);
}

/**
 * @param TestResponse<Symfony\Component\HttpFoundation\Response> $response
 * @return array<int, array<int, string|null>>
 */
function reportsCsv(TestResponse $response): array
{
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, $response->assertOk()->streamedContent());
    rewind($stream);

    $rows = [];

    while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
        $rows[] = $row;
    }

    fclose($stream);

    return $rows;
}

function baselineSession(Organization $organization, User $user, ?Project $project = null): TrackingSession
{
    return $organization->run(function () use ($user, $project): TrackingSession {
        $attributes = $project instanceof Project
            ? ['task_id' => Task::factory()->create(['project_id' => $project->id])->id]
            : [];

        return TrackingSession::factory()->startedBy($user)->create($attributes);
    });
}

/**
 * Inserts one activity row per minute, starting at `$from` in `$timezone`, with keyboard and mouse both at `$activity`, inside a time entry.
 */
function trackActivity(TrackingSession $session, string $from, int $minutes, int $activity, string $timezone = 'UTC'): void
{
    untrackedActivity($session, $from, $minutes, $activity, $timezone);
    trackTimeEntry($session, $from, $minutes, $timezone);
}

/**
 * Activity rows with no time entry around them, like minutes the member discarded at the idle prompt.
 */
function untrackedActivity(TrackingSession $session, string $from, int $minutes, int $activity, string $timezone = 'UTC'): void
{
    $start = CarbonImmutable::parse($from, $timezone)->utc();
    $rows  = [];

    for ($minute = 0; $minute < $minutes; $minute++) {
        $rows[] = [
            'organization_id'           => $session->organization_id,
            'tracking_session_id'       => $session->id,
            'keyboard_activity_percent' => $activity,
            'mouse_activity_percent'    => $activity,
            'captured_at'               => $start->addMinutes($minute)->format('Y-m-d H:i:s'),
            'created_at'                => now(),
            'updated_at'                => now(),
        ];
    }

    foreach (array_chunk($rows, 500) as $chunk) {
        DB::table('activities')->insert($chunk);
    }
}

/**
 * A finished time entry covering `$minutes` from `$from` on the session's task, with the timer period that produced it, so its activity counts as tracked time.
 */
function trackTimeEntry(TrackingSession $session, string $from, int $minutes, string $timezone = 'UTC'): void
{
    $start = CarbonImmutable::parse($from, $timezone)->utc();
    $span  = ['started_at' => $start->format('Y-m-d H:i:s'), 'ended_at' => $start->addMinutes($minutes)->format('Y-m-d H:i:s')];

    $entryId = DB::table('time_entries')->insertGetId([
        'organization_id' => $session->organization_id,
        'project_id'      => DB::table('tasks')->where('id', $session->task_id)->value('project_id'),
        'task_id'         => $session->task_id,
        'user_id'         => $session->user_id,
        ...$span,
        'captured_seconds' => $minutes * 60,
        'tracked_seconds'  => $minutes * 60,
        'created_at'       => now(),
        'updated_at'       => now(),
    ]);

    DB::table('tracking_session_periods')->insert([
        'tracking_session_id' => $session->id,
        'time_entry_id'       => $entryId,
        ...$span,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * Gives `$session`'s person a usual level: one 10-minute block at `$activity` on each of the `$days` days before `$periodStart`.
 */
function trackBaseline(TrackingSession $session, string $periodStart, int $activity, int $days = 10, string $timezone = 'UTC'): void
{
    $first = CarbonImmutable::parse($periodStart, $timezone);

    for ($day = 1; $day <= $days; $day++) {
        trackActivity($session, $first->subDays($day)->format('Y-m-d') . ' 10:00', 10, $activity, $timezone);
    }
}

const ESTIMATE_HOUR = 3600;

function estimateTask(Organization $organization, Project $project, string $key, ?float $points, int $trackedSeconds = 0, array $attributes = [], ?User $trackedBy = null): JiraTask
{
    $jiraTask = $organization->run(function () use ($project, $key, $points, $attributes): JiraTask {
        $jiraProject = JiraProject::query()->where('project_id', $project->id)->first()
            ?? JiraProject::factory()->for(JiraConnection::query()->first() ?? JiraConnection::factory()->synced())->linkedTo($project)->create();

        $jiraTask = JiraTask::factory()->for($jiraProject)->create([
            'key'             => $key,
            'name'            => "{$key} title",
            'estimate_points' => $points,
            'completed_at'    => CarbonImmutable::parse('2026-10-21 12:00:00', 'UTC'),
            ...$attributes,
        ]);

        Task::factory()->fromJira($jiraTask)->create(['project_id' => $project->id]);

        return $jiraTask;
    });

    if ($trackedSeconds > 0) {
        estimateTrack($organization, $jiraTask, $trackedSeconds, $trackedBy);
    }

    return $jiraTask;
}

function estimateTrack(Organization $organization, JiraTask $jiraTask, int $seconds, ?User $user = null, string $startedAt = '2026-10-20 10:00:00'): void
{
    $task = $organization->run(fn() => Task::query()->where('jira_task_id', $jiraTask->id)->sole());
    $user ??= $organization->users()->firstOrFail();

    userDashboardEntry($organization, $user, CarbonImmutable::parse($startedAt, 'UTC'), $seconds, ['project_id' => $task->project_id, 'task_id' => $task->id]);
}

function estimatesExport(User $viewer, array $query = []): TestResponse
{
    return actingAs($viewer)->get(route('reports.estimates.export', ['organization' => $viewer->currentOrganization->slug, ...$query]));
}

function estimatesProps(User $viewer, array $query = []): array
{
    return reportsProps($viewer, ['tab' => 'estimates', 'estimate_group' => 'task', ...$query])['estimates'];
}

/** @return array{Organization, User, Alert, Task} */
function hoursFixture(int $trackedSeconds, float $everyHours = 2, bool $active = true): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    [$alert, $task] = $organization->run(function () use ($organization, $member, $trackedSeconds, $everyHours, $active) {
        $project = Project::factory()->create(['name' => 'Design']);

        DB::table('project_user')->insert([
            'organization_id' => $organization->id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $task = Task::factory()->create(['project_id' => $project->id, 'title' => 'Design system audit']);

        $factory = Alert::factory()->hourly($everyHours)->notifying(AlertRecipient::Member);
        $alert   = ($active ? $factory : $factory->paused())->create([
            'name'    => 'Hourly check-in',
            'message' => 'You have added {hours} to {task}. Keep the description up to date.',
        ]);

        TimeEntry::factory()->create([
            'project_id'       => $project->id,
            'task_id'          => $task->id,
            'user_id'          => $member->id,
            'tracked_seconds'  => $trackedSeconds,
            'captured_seconds' => $trackedSeconds,
        ]);

        return [$alert, $task];
    });

    return [$organization, $member, $alert, $task];
}

function runEvaluate(Organization $organization): int
{
    return $organization->run(fn(): int => app(EvaluateAlerts::class)->handle());
}

function mcpTokenFor(User $user, Organization $organization): string
{
    return app(CreateMcpToken::class)->handle($user, $organization)->plainTextToken;
}

/** @param array<string, mixed> $params */
function mcpRequest(Organization $organization, ?string $token, string $method, array $params = []): TestResponse
{
    // The sanctum guard keeps the last user between requests of one test; each MCP call must authenticate its own token.
    app('auth')->forgetGuards();

    return postJson(
        route('mcp.chronos', ['organization' => $organization->slug]),
        ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params],
        $token === null ? [] : ['Authorization' => "Bearer {$token}"],
    );
}

/**
 * @param array<string, mixed> $arguments
 *
 * @return array<string, mixed>
 */
function mcpTool(User $user, Organization $organization, string $tool, array $arguments = []): array
{
    $result = mcpRequest($organization, mcpTokenFor($user, $organization), 'tools/call', ['name' => $tool, 'arguments' => $arguments])
        ->assertOk()
        ->json('result');

    expect($result['isError'])->toBeFalse(json_encode($result['content'] ?? []) ?: '');

    return $result['structuredContent'];
}

/**
 * Passport signs tokens with an RSA key pair. Tests get one in memory instead
 * of the storage/ files that `passport:keys` writes.
 */
function usePassportKeys(): void
{
    static $keys = null;

    if ($keys === null) {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privateKey);
        $keys = ['private' => $privateKey, 'public' => openssl_pkey_get_details($key)['key']];
    }

    config(['passport.private_key' => $keys['private'], 'passport.public_key' => $keys['public']]);
}

/**
 * Connects an AI assistant the way claude.ai does: it registers itself, the
 * person approves it on the consent page, and it trades the code for tokens
 * with PKCE.
 *
 * @return array{clientId: string, accessToken: string, refreshToken: string}
 */
function connectMcpAssistant(User $user, string $clientName = 'Claude'): array
{
    $redirectUri = 'https://claude.ai/api/mcp/auth_callback';
    $verifier    = Str::random(64);

    $clientId = (string) postJson(route('mcp.oauth.register'), ['client_name' => $clientName, 'redirect_uris' => [$redirectUri]])
        ->assertCreated()
        ->json('client_id');

    $authToken = actingAs($user)
        ->get(route('passport.authorizations.authorize', [
            'client_id'             => $clientId,
            'redirect_uri'          => $redirectUri,
            'response_type'         => 'code',
            'scope'                 => 'mcp:use',
            'state'                 => 'state-value',
            'code_challenge'        => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]))
        ->assertOk()
        ->inertiaProps('authToken');

    $location = (string) actingAs($user)
        ->post(route('passport.authorizations.approve'), ['auth_token' => $authToken])
        ->assertRedirect()
        ->headers->get('Location');

    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect($location)->toStartWith($redirectUri . '?')
        ->and($query['state'] ?? null)->toBe('state-value');

    app('auth')->forgetGuards();

    $tokens = postJson(route('passport.token'), [
        'grant_type'    => 'authorization_code',
        'client_id'     => $clientId,
        'redirect_uri'  => $redirectUri,
        'code_verifier' => $verifier,
        'code'          => $query['code'] ?? null,
    ])->assertOk();

    app('auth')->forgetGuards();

    return [
        'clientId'     => $clientId,
        'accessToken'  => (string) $tokens->json('access_token'),
        'refreshToken' => (string) $tokens->json('refresh_token'),
    ];
}

/**
 * An organization whose admin gets the weekly team summary, with the clock on
 * Monday 2026-11-23 at the given local time (the summarised week is Nov 16–22).
 *
 * @return array{admin: User, organization: Organization, project: Project}
 */
function summaryOrganization(string $timezone = 'America/Sao_Paulo', string $now = '2026-11-23 07:00:00'): array
{
    test()->travelTo(CarbonImmutable::parse($now, $timezone));

    $admin        = User::factory()->withOrganization(role: DefaultOrganizationRoles::ADMIN)->create(['name' => 'Ada Admin']);
    $organization = $admin->currentOrganization;
    $organization->update(['timezone' => $timezone]);

    DB::table('organization_user')
        ->where('organization_id', $organization->id)
        ->where('user_id', $admin->id)
        ->update(['created_at' => CarbonImmutable::parse('2026-01-05 09:00:00', $timezone)->utc()]);
    $project = $organization->run(fn() => Project::factory()->create(['name' => 'Apollo']));

    return ['admin' => $admin, 'organization' => $organization, 'project' => $project];
}

function summaryMember(Organization $organization, string $name, string $role = DefaultOrganizationRoles::MEMBER, string $joinedOn = '2026-01-05'): User
{
    $user = activeMemberOf($organization, $role);
    $user->update(['name' => $name]);

    DB::table('organization_user')
        ->where('organization_id', $organization->id)
        ->where('user_id', $user->id)
        ->update(['created_at' => CarbonImmutable::parse($joinedOn . ' 09:00:00', $organization->resolvedTimezone())->utc()]);

    return $user;
}

/** Tracks time, or with $manual adds it by hand the way CreateTimeEntry records it. */
function summaryTrack(Organization $organization, User $user, Project $project, string $localStart, int $seconds, bool $manual = false): TimeEntry
{
    $startedAt = CarbonImmutable::parse($localStart, $organization->resolvedTimezone())->utc();
    $entry     = userDashboardEntry($organization, $user, $startedAt, $seconds, ['project_id' => $project->id, 'manually_adjusted_at' => $manual ? now() : null]);

    if ($manual) {
        manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Created, [
            'before' => [],
            'after'  => manualTimeSnapshot($startedAt->toDateTimeString(), $startedAt->addSeconds($seconds)->toDateTimeString(), $project->id),
        ], $startedAt->addSeconds($seconds)->toDateTimeString());
    }

    return $entry;
}

function summaryWorkWeek(Organization $organization, User $user, Project $project, int $secondsPerDay = 28800): void
{
    foreach (['16', '17', '18', '19', '20'] as $day) {
        summaryTrack($organization, $user, $project, "2026-11-{$day} 09:00:00", $secondsPerDay);
    }
}

function summaryPto(Organization $organization, User $user, string $localDate): void
{
    $startedAt = CarbonImmutable::parse($localDate . ' 09:00:00', $organization->resolvedTimezone())->utc();

    $organization->run(fn() => TimeEntry::factory()->pto()->create([
        'user_id'    => $user->id,
        'started_at' => $startedAt,
        'ended_at'   => $startedAt->addHours(8),
    ]));
}

function summarySend(): void
{
    test()->artisan('team-summaries:send')->assertSuccessful();
}

/** @return list<WeeklyTeamSummary> */
function summariesSentTo(User $user): array
{
    /** @var list<WeeklyTeamSummary> $sent */
    $sent = Notification::sent($user, WeeklyTeamSummary::class)->values()->all();

    return $sent;
}

/** @return array<string, array{trackedSeconds: int, targetSeconds: int, flags: list<string>}> */
function summaryRows(WeeklyTeamSummary $summary): array
{
    $rows = [];

    foreach ($summary->rows as $row) {
        $rows[$row->name] = [
            'trackedSeconds' => $row->trackedSeconds,
            'targetSeconds'  => $row->targetSeconds,
            'flags'          => array_map(fn($flag) => $flag->value, $row->flags),
        ];
    }

    return $rows;
}

function summarizeActivityUntil(Organization $organization, string $until): void
{
    $organization->run(fn() => app(SummarizeOrganizationActivity::class)->handle(
        $organization,
        CarbonImmutable::parse('2000-01-01', 'UTC'),
        CarbonImmutable::parse($until, 'UTC'),
        advanceWatermark: true,
    ));
}

function withoutActivitySummary(Organization $organization): void
{
    $organization->forceFill(['activity_summarized_until' => null])->save();
}
