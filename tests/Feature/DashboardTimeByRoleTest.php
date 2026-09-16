<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\Role;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/**
 * @param array<string, mixed> $query
 *
 * @return array<int, array{slug: string, name: string, hours: float, share: int}>
 */
function timeByRolePayload(User $user, array $query = []): array
{
    $url = route('dashboard.index', [
        'organization' => $user->currentOrganization->slug,
        ...$query,
    ]);

    actingAs($user);

    $page = get($url)->viewData('page');

    /** @var array<int, array{slug: string, name: string, hours: float, share: int}> $payload */
    $payload = get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard',
        'X-Inertia-Partial-Data'      => 'timeByRole',
    ])->viewData('page')['props']['timeByRole'];

    return $payload;
}

/**
 * @param array<int, array{slug: string, name: string, hours: float, share: int}> $payload
 *
 * @return array{slug: string, name: string, hours: float, share: int}
 */
function roleRow(array $payload, string $slug): array
{
    /** @var array{slug: string, name: string, hours: float, share: int} $row */
    $row = collect($payload)->firstWhere('slug', $slug) ?? [];

    return $row;
}

function memberHoldingRole(User $owner, string $role): User
{
    $member = User::factory()->create();

    $owner->currentOrganization->users()->attach($member, ['role' => $role]);

    return $member;
}

/** @return array{slots: array<int, string>, hours: float} */
function roleWidgetSurfaceFor(User $user): array
{
    $url = route('dashboard.index', ['organization' => $user->currentOrganization->slug]);

    actingAs($user);

    $page = get($url)->viewData('page');

    /** @var array{hours: float} $total */
    $total = get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard',
        'X-Inertia-Partial-Data'      => 'totalTracked',
    ])->viewData('page')['props']['totalTracked'];

    return ['slots' => array_keys($page['deferredProps']), 'hours' => $total['hours']];
}

test('each role carries the tracked time of the members who hold it', function () {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);
    $manager   = memberHoldingRole($owner, DefaultOrganizationRoles::MANAGER);

    $owner->currentOrganization->run(function () use ($developer, $manager) {
        TimeEntry::factory()->forUser($developer->id)->lasting(20 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($manager->id)->lasting(5 * 3600)->onDay(Carbon::today())->create();
    });

    $payload = timeByRolePayload($owner);

    expect(roleRow($payload, DefaultOrganizationRoles::MEMBER))
        ->toBe(['slug' => 'member', 'name' => 'Developer', 'hours' => 20.0, 'share' => 80])
        ->and(roleRow($payload, DefaultOrganizationRoles::MANAGER))
        ->toBe(['slug' => 'manager', 'name' => 'Product Manager', 'hours' => 5.0, 'share' => 20]);
});

test('rows are ordered by hours, descending', function () {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);
    $manager   = memberHoldingRole($owner, DefaultOrganizationRoles::MANAGER);

    $owner->currentOrganization->run(function () use ($owner, $developer, $manager) {
        TimeEntry::factory()->forUser($manager->id)->lasting(2 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($developer->id)->lasting(9 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($owner->id)->lasting(4 * 3600)->onDay(Carbon::today())->create();
    });

    expect(collect(timeByRolePayload($owner))->pluck('hours')->all())
        ->toBe([9.0, 4.0, 2.0, 0.0]);
});

test('a role holding every tracked hour reads the whole share', function () {
    $owner = User::factory()->withOrganization()->create();

    $owner->currentOrganization->run(function () use ($owner) {
        TimeEntry::factory()->forUser($owner->id)->lasting(3 * 3600)->onDay(Carbon::today())->create();
    });

    expect(roleRow(timeByRolePayload($owner), DefaultOrganizationRoles::OWNER)['share'])->toBe(100);
});

test('shares are whole percentages and are allowed not to add up to one hundred', function () {
    $owner   = User::factory()->withOrganization()->create();
    $admin   = memberHoldingRole($owner, DefaultOrganizationRoles::ADMIN);
    $manager = memberHoldingRole($owner, DefaultOrganizationRoles::MANAGER);

    $owner->currentOrganization->run(function () use ($owner, $admin, $manager) {
        foreach ([$owner, $admin, $manager] as $member) {
            TimeEntry::factory()->forUser($member->id)->lasting(3600)->onDay(Carbon::today())->create();
        }
    });

    expect(collect(timeByRolePayload($owner))->sum('share'))->toBe(99);
});

test('the project filter narrows both the hours and the shares', function () {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);

    $projectId = $owner->currentOrganization->run(function () use ($owner, $developer) {
        $counted = Project::factory()->create();
        $ignored = Project::factory()->create();

        TimeEntry::factory()->forUser($developer->id)->forProject($counted)
            ->lasting(6 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($owner->id)->forProject($ignored)
            ->lasting(2 * 3600)->onDay(Carbon::today())->create();

        return $counted->id;
    });

    $payload = timeByRolePayload($owner, ['project' => $projectId]);

    expect(roleRow($payload, DefaultOrganizationRoles::MEMBER))
        ->toBe(['slug' => 'member', 'name' => 'Developer', 'hours' => 6.0, 'share' => 100])
        ->and(roleRow($payload, DefaultOrganizationRoles::OWNER)['hours'])->toBe(0.0);
});

test('the person filter leaves only the role that person holds carrying hours', function () {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);

    $owner->currentOrganization->run(function () use ($owner, $developer) {
        TimeEntry::factory()->forUser($developer->id)->lasting(4 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($owner->id)->lasting(7 * 3600)->onDay(Carbon::today())->create();
    });

    $payload = timeByRolePayload($owner, ['person' => $developer->id]);

    expect(roleRow($payload, DefaultOrganizationRoles::MEMBER)['hours'])->toBe(4.0)
        ->and(roleRow($payload, DefaultOrganizationRoles::OWNER)['hours'])->toBe(0.0);
});

test('the rows re-resolve when the range changes', function () {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);

    $owner->currentOrganization->run(function () use ($developer) {
        TimeEntry::factory()->forUser($developer->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($developer->id)->lasting(5 * 3600)
            ->onDay(Carbon::today()->subDays(10))->create();
    });

    expect(roleRow(timeByRolePayload($owner), DefaultOrganizationRoles::MEMBER)['hours'])->toBe(1.0)
        ->and(roleRow(timeByRolePayload($owner, ['range' => 14]), DefaultOrganizationRoles::MEMBER)['hours'])
        ->toBe(6.0);
});

test('the role filter reduces the widget to that one row', function () {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);

    $owner->currentOrganization->run(function () use ($owner, $developer) {
        TimeEntry::factory()->forUser($developer->id)->lasting(4 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($owner->id)->lasting(6 * 3600)->onDay(Carbon::today())->create();
    });

    expect(timeByRolePayload($owner, ['role' => [DefaultOrganizationRoles::MEMBER]]))
        ->toBe([['slug' => 'member', 'name' => 'Developer', 'hours' => 4.0, 'share' => 100]]);
});

test('filtering by a role that tracked nothing shows that row alone, at zero', function () {
    $owner = User::factory()->withOrganization()->create();

    $owner->currentOrganization->run(function () use ($owner) {
        TimeEntry::factory()->forUser($owner->id)->lasting(3600)->onDay(Carbon::today())->create();
    });

    expect(timeByRolePayload($owner, ['role' => [DefaultOrganizationRoles::MANAGER]]))
        ->toBe([['slug' => 'manager', 'name' => 'Product Manager', 'hours' => 0.0, 'share' => 0]]);
});

test('filtering by multiple roles shows exactly those rows', function () {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);
    $manager   = memberHoldingRole($owner, DefaultOrganizationRoles::MANAGER);

    $owner->currentOrganization->run(function () use ($developer, $manager) {
        TimeEntry::factory()->forUser($developer->id)->lasting(4 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($manager->id)->lasting(2 * 3600)->onDay(Carbon::today())->create();
    });

    $payload = timeByRolePayload($owner, ['role' => [
        DefaultOrganizationRoles::MEMBER,
        DefaultOrganizationRoles::MANAGER,
    ]]);

    expect(collect($payload)->pluck('slug')->sort()->values()->all())->toBe(['manager', 'member']);
});

test('the rows add up to the total the first card shows', function () {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);
    $manager   = memberHoldingRole($owner, DefaultOrganizationRoles::MANAGER);

    $owner->currentOrganization->run(function () use ($owner, $developer, $manager) {
        TimeEntry::factory()->forUser($developer->id)->lasting(7 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($manager->id)->lasting(2 * 3600)->onDay(Carbon::today()->subDay())->create();
        TimeEntry::factory()->forUser($owner->id)->lasting(3600)->onDay(Carbon::today()->subDays(3))->create();
    });

    $distributed = collect(timeByRolePayload($owner))->sum('hours');

    $url  = route('dashboard.index', ['organization' => $owner->currentOrganization->slug]);
    $page = actingAs($owner)->get($url)->viewData('page');

    /** @var array{hours: float} $totalTracked */
    $totalTracked = actingAs($owner)
        ->withHeaders([
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard',
            'X-Inertia-Partial-Data'      => 'totalTracked',
        ])
        ->get($url)
        ->viewData('page')['props']['totalTracked'];

    expect($distributed)->toEqualWithDelta($totalTracked['hours'], 0.1);
});

test('roles with no tracked time are still listed', function () {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);

    $owner->currentOrganization->run(function () use ($developer) {
        TimeEntry::factory()->forUser($developer->id)->lasting(4 * 3600)->onDay(Carbon::today())->create();
    });

    expect(roleRow(timeByRolePayload($owner), DefaultOrganizationRoles::ADMIN))
        ->toBe(['slug' => 'admin', 'name' => 'Workspace Admin', 'hours' => 0.0, 'share' => 0]);
});

test('an organization with no tracked time lists every role at zero rather than nothing', function () {
    $owner = User::factory()->withOrganization()->create();

    expect(timeByRolePayload($owner))->toBe([
        ['slug' => 'member', 'name' => 'Developer', 'hours' => 0.0, 'share' => 0],
        ['slug' => 'owner', 'name' => 'Owner', 'hours' => 0.0, 'share' => 0],
        ['slug' => 'manager', 'name' => 'Product Manager', 'hours' => 0.0, 'share' => 0],
        ['slug' => 'admin', 'name' => 'Workspace Admin', 'hours' => 0.0, 'share' => 0],
    ]);
});

test('a role the organization defined for itself gets its own row', function () {
    $owner   = User::factory()->withOrganization()->create();
    $analyst = User::factory()->create();

    $slug = $owner->currentOrganization->run(
        fn() => Role::factory()->create(['name' => 'Data Analyst', 'slug' => 'data-analyst-ab12'])->slug
    );

    $owner->currentOrganization->users()->attach($analyst, ['role' => $slug]);

    $owner->currentOrganization->run(function () use ($analyst) {
        TimeEntry::factory()->forUser($analyst->id)->lasting(3 * 3600)->onDay(Carbon::today())->create();
    });

    expect(roleRow(timeByRolePayload($owner), $slug))
        ->toBe(['slug' => $slug, 'name' => 'Data Analyst', 'hours' => 3.0, 'share' => 100]);
});

test('the reserved custom role placeholder never gets a row', function () {
    $owner = User::factory()->withOrganization()->create();

    expect(collect(timeByRolePayload($owner))->pluck('slug'))
        ->not->toContain(DefaultOrganizationRoles::CUSTOM);
});

test('hours follow the role the member holds now, not the one they held while tracking', function () {
    $owner  = User::factory()->withOrganization()->create();
    $member = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);

    $owner->currentOrganization->run(function () use ($member) {
        TimeEntry::factory()->forUser($member->id)->lasting(8 * 3600)->onDay(Carbon::today())->create();
    });

    expect(roleRow(timeByRolePayload($owner), DefaultOrganizationRoles::MEMBER)['hours'])->toBe(8.0);

    $owner->currentOrganization->users()
        ->updateExistingPivot($member->id, ['role' => DefaultOrganizationRoles::MANAGER]);

    $payload = timeByRolePayload($owner);

    expect(roleRow($payload, DefaultOrganizationRoles::MANAGER)['hours'])->toBe(8.0)
        ->and(roleRow($payload, DefaultOrganizationRoles::MEMBER)['hours'])->toBe(0.0);
});

test('a deactivated member keeps contributing their hours to their role', function () {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);

    $owner->currentOrganization->run(function () use ($developer) {
        TimeEntry::factory()->forUser($developer->id)->lasting(5 * 3600)->onDay(Carbon::today())->create();
    });

    $owner->currentOrganization->users()->updateExistingPivot($developer->id, ['deactivated_at' => now()]);

    expect(roleRow(timeByRolePayload($owner), DefaultOrganizationRoles::MEMBER)['hours'])->toBe(5.0);
});

test('roles on equal hours are ordered by name so the list does not shuffle', function () {
    $owner   = User::factory()->withOrganization()->create();
    $admin   = memberHoldingRole($owner, DefaultOrganizationRoles::ADMIN);
    $manager = memberHoldingRole($owner, DefaultOrganizationRoles::MANAGER);

    $owner->currentOrganization->run(function () use ($admin, $manager) {
        TimeEntry::factory()->forUser($manager->id)->lasting(2 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($admin->id)->lasting(2 * 3600)->onDay(Carbon::today())->create();
    });

    expect(collect(timeByRolePayload($owner))->pluck('name')->all())
        ->toBe(['Product Manager', 'Workspace Admin', 'Developer', 'Owner']);
});

test('a product manager sees the distribution of their projects only', function () {
    $manager  = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();
    $teammate = memberHoldingRole($manager, DefaultOrganizationRoles::MEMBER);
    $outsider = memberHoldingRole($manager, DefaultOrganizationRoles::MEMBER);

    $manager->currentOrganization->run(function () use ($manager, $teammate, $outsider) {
        $own       = Project::factory()->create();
        $elsewhere = Project::factory()->create();

        DB::table('project_user')->insert([
            ['project_id' => $own->id, 'user_id' => $manager->id, 'created_at' => now(), 'updated_at' => now()],
            ['project_id' => $own->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TimeEntry::factory()->forUser($teammate->id)->forProject($own)
            ->lasting(3 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($outsider->id)->forProject($elsewhere)
            ->lasting(40 * 3600)->onDay(Carbon::today())->create();
    });

    expect(roleRow(timeByRolePayload($manager), DefaultOrganizationRoles::MEMBER)['hours'])->toBe(3.0);
});

test('a developer is denied the role distribution and keeps only their own hours', function () {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();
    $teammate  = memberHoldingRole($developer, DefaultOrganizationRoles::MEMBER);

    $developer->currentOrganization->run(function () use ($developer, $teammate) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            ['project_id' => $project->id, 'user_id' => $developer->id, 'created_at' => now(), 'updated_at' => now()],
            ['project_id' => $project->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TimeEntry::factory()->forUser($developer->id)->forProject($project)
            ->lasting(2 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($teammate->id)->forProject($project)
            ->lasting(9 * 3600)->onDay(Carbon::today())->create();
    });

    $surface = roleWidgetSurfaceFor($developer);

    expect($surface['slots'])->not->toContain('timeByRole')
        ->and($surface['hours'])->toBe(2.0);
});
