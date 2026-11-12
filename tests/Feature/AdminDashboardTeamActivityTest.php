<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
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
 * @return array{data: array<int, array{userId: int, name: string, avatar: ?string, role: string, hours: float}>, current_page: int, last_page: int, total: int}
 */
function teamActivityResponse(User $user, array $query = []): array
{
    $url = route('dashboard.admin', [
        'organization' => $user->currentOrganization->slug,
        ...$query,
    ]);

    actingAs($user);

    $page = get($url)->viewData('page');

    /** @var array{data: array<int, array{userId: int, name: string, avatar: ?string, role: string, hours: float}>, current_page: int, last_page: int, total: int} $response */
    $response = get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard/admin',
        'X-Inertia-Partial-Data'      => 'teamActivity',
    ])->viewData('page')['props']['teamActivity'];

    return $response;
}

/**
 * @param array<string, mixed> $query
 *
 * @return array<int, array{userId: int, name: string, avatar: ?string, role: string, hours: float}>
 */
function teamActivityPayload(User $user, array $query = []): array
{
    return teamActivityResponse($user, $query)['data'];
}

/**
 * @param array<int, array{userId: int, name: string, avatar: ?string, role: string, hours: float}> $payload
 *
 * @return array{userId: int, name: string, avatar: ?string, role: string, hours: float}
 */
function memberRow(array $payload, User $member): array
{
    /** @var array{userId: int, name: string, avatar: ?string, role: string, hours: float} $row */
    $row = collect($payload)->firstWhere('userId', $member->id) ?? [];

    return $row;
}

function memberHoldingRole(User $owner, string $role): User
{
    $member = User::factory()->create();

    $owner->currentOrganization->users()->attach($member, ['role_id' => $owner->currentOrganization->roleIdFor($role)]);

    return $member;
}

/** @return array{slots: array<int, string>, hours: float} */
function teamActivitySurfaceFor(User $user): array
{
    $url = route('dashboard.admin', ['organization' => $user->currentOrganization->slug]);

    actingAs($user);

    $page = get($url)->viewData('page');

    /** @var array{hours: float} $total */
    $total = get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard/admin',
        'X-Inertia-Partial-Data'      => 'totalTracked',
    ])->viewData('page')['props']['totalTracked'];

    return ['slots' => array_keys($page['deferredProps']), 'hours' => $total['hours']];
}

test('each row carries the member identity and their tracked hours', function (): void {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);

    $owner->currentOrganization->run(function () use ($developer): void {
        TimeEntry::factory()->forUser($developer->id)->lasting(6 * 3600)->onDay(Carbon::today())->create();
    });

    expect(memberRow(teamActivityPayload($owner), $developer))->toBe([
        'userId' => $developer->id,
        'name'   => $developer->name,
        'avatar' => $developer->avatar,
        'role'   => 'Developer',
        'hours'  => 6.0,
    ]);
});

test('rows are ordered by hours, descending', function (): void {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);
    $manager   = memberHoldingRole($owner, DefaultOrganizationRoles::MANAGER);

    $owner->currentOrganization->run(function () use ($owner, $developer, $manager): void {
        TimeEntry::factory()->forUser($manager->id)->lasting(2 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($developer->id)->lasting(9 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($owner->id)->lasting(4 * 3600)->onDay(Carbon::today())->create();
    });

    expect(collect(teamActivityPayload($owner))->pluck('hours')->all())
        ->toBe([9.0, 4.0, 2.0]);
});

test('members with no tracked time are still listed, at zero', function (): void {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);

    expect(memberRow(teamActivityPayload($owner), $developer)['hours'])->toBe(0.0);
});

test('an organization with no members but the owner still lists the owner at zero', function (): void {
    $owner = User::factory()->withOrganization()->create();

    expect(teamActivityPayload($owner))->toBe([[
        'userId' => $owner->id,
        'name'   => $owner->name,
        'avatar' => $owner->avatar,
        'role'   => 'Owner',
        'hours'  => 0.0,
    ]]);
});

test('the project filter narrows hours but keeps every member listed', function (): void {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);

    $projectId = $owner->currentOrganization->run(function () use ($developer) {
        $counted = Project::factory()->create();
        $ignored = Project::factory()->create();

        TimeEntry::factory()->forUser($developer->id)->forProject($counted)
            ->lasting(6 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($developer->id)->forProject($ignored)
            ->lasting(2 * 3600)->onDay(Carbon::today())->create();

        return $counted->id;
    });

    $payload = teamActivityPayload($owner, ['project' => $projectId]);

    expect($payload)->toHaveCount(2)
        ->and(memberRow($payload, $developer)['hours'])->toBe(6.0);
});

test('the person filter reduces the roster to that one member', function (): void {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);

    $owner->currentOrganization->run(function () use ($developer): void {
        TimeEntry::factory()->forUser($developer->id)->lasting(4 * 3600)->onDay(Carbon::today())->create();
    });

    expect(teamActivityPayload($owner, ['person' => $developer->id]))->toBe([[
        'userId' => $developer->id,
        'name'   => $developer->name,
        'avatar' => $developer->avatar,
        'role'   => 'Developer',
        'hours'  => 4.0,
    ]]);
});

test('the role filter reduces the roster to members holding that role', function (): void {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);

    expect(collect(teamActivityPayload($owner, ['role' => DefaultOrganizationRoles::MEMBER]))->pluck('userId')->all())
        ->toBe([$developer->id]);
});

test('the rows re-resolve when the range changes', function (): void {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);

    $owner->currentOrganization->run(function () use ($developer): void {
        TimeEntry::factory()->forUser($developer->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($developer->id)->lasting(5 * 3600)
            ->onDay(Carbon::today()->subDays(10))->create();
    });

    expect(memberRow(teamActivityPayload($owner), $developer)['hours'])->toBe(1.0)
        ->and(memberRow(teamActivityPayload($owner, ['range' => 14]), $developer)['hours'])->toBe(6.0);
});

test('a deactivated member drops off the roster', function (): void {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);

    $owner->currentOrganization->users()->updateExistingPivot($developer->id, ['deactivated_at' => now()]);

    expect(collect(teamActivityPayload($owner))->pluck('userId'))->not->toContain($developer->id);
});

test('a member holding a role the organization defined for itself carries that role name', function (): void {
    $owner   = User::factory()->withOrganization()->create();
    $analyst = User::factory()->create();

    $slug = $owner->currentOrganization->run(
        fn() => Role::factory()->create(['name' => 'Data Analyst', 'slug' => 'data-analyst-ab12'])->slug
    );

    $owner->currentOrganization->users()->attach($analyst, ['role_id' => $owner->currentOrganization->roleIdFor($slug)]);

    expect(memberRow(teamActivityPayload($owner), $analyst)['role'])->toBe('Data Analyst');
});

test('rows on equal hours are ordered by name so the list does not shuffle', function (): void {
    $owner = User::factory()->withOrganization()->create(['name' => 'Bravo']);
    $alpha = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);
    $alpha->update(['name' => 'Alpha']);

    $owner->currentOrganization->run(function () use ($owner, $alpha): void {
        TimeEntry::factory()->forUser($owner->id)->lasting(2 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($alpha->id)->lasting(2 * 3600)->onDay(Carbon::today())->create();
    });

    expect(collect(teamActivityPayload($owner))->pluck('name')->all())
        ->toBe(['Alpha', 'Bravo']);
});

test('a product manager sees only their own team roster and hours', function (): void {
    $manager  = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate = memberHoldingRole($manager, DefaultOrganizationRoles::MEMBER);
    $outsider = memberHoldingRole($manager, DefaultOrganizationRoles::MEMBER);

    $manager->currentOrganization->run(function () use ($manager, $teammate, $outsider): void {
        $own       = Project::factory()->create();
        $elsewhere = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $own->organization_id, 'project_id' => $own->id, 'user_id' => $manager->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $own->organization_id, 'project_id' => $own->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TimeEntry::factory()->forUser($teammate->id)->forProject($own)
            ->lasting(3 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($outsider->id)->forProject($elsewhere)
            ->lasting(40 * 3600)->onDay(Carbon::today())->create();
    });

    $payload = teamActivityPayload($manager);

    expect(collect($payload)->pluck('userId'))->not->toContain($outsider->id)
        ->and(memberRow($payload, $teammate)['hours'])->toBe(3.0);
});

test('a developer is denied the team roster and keeps only their own hours', function (): void {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate  = memberHoldingRole($developer, DefaultOrganizationRoles::MEMBER);

    $developer->currentOrganization->run(function () use ($developer, $teammate): void {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $developer->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TimeEntry::factory()->forUser($developer->id)->forProject($project)
            ->lasting(2 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($teammate->id)->forProject($project)
            ->lasting(9 * 3600)->onDay(Carbon::today())->create();
    });

    $surface = teamActivitySurfaceFor($developer);

    expect($surface['slots'])->not->toContain('teamActivity')
        ->and($surface['hours'])->toBe(2.0);
});

test('another organization members and tracked time never reach the roster', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $other = Organization::factory()->create();

    $other->run(function (): void {
        TimeEntry::factory()->lasting(36000)->onDay(Carbon::today())->create();
    });

    expect(teamActivityPayload($owner))->toHaveCount(1);
});

test('the roster defaults to 10 members per page', function (): void {
    $owner = User::factory()->withOrganization()->create();

    User::factory()->count(12)->create()->each(
        fn(User $member) => $owner->currentOrganization->users()
            ->attach($member, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)])
    );

    $response = teamActivityResponse($owner);

    expect($response['data'])->toHaveCount(10)
        ->and($response['total'])->toBe(13)
        ->and($response['current_page'])->toBe(1)
        ->and($response['last_page'])->toBe(2);
});

test('a second page returns the remaining members without repeating the first page', function (): void {
    $owner = User::factory()->withOrganization()->create();

    User::factory()->count(12)->create()->each(
        fn(User $member) => $owner->currentOrganization->users()
            ->attach($member, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)])
    );

    $first  = teamActivityResponse($owner);
    $second = teamActivityResponse($owner, ['teamActivityPage' => 2]);

    $firstIds  = collect($first['data'])->pluck('userId')->all();
    $secondIds = collect($second['data'])->pluck('userId')->all();

    expect($second['data'])->toHaveCount(3)
        ->and($second['current_page'])->toBe(2)
        ->and(array_intersect($firstIds, $secondIds))->toBeEmpty();
});

test('a member row carries the uploaded icon instead of the google photo', function (): void {
    $owner     = User::factory()->withOrganization()->create();
    $developer = memberHoldingRole($owner, DefaultOrganizationRoles::MEMBER);
    giveUploadedIcon($developer);

    $owner->currentOrganization->run(function () use ($developer): void {
        TimeEntry::factory()->forUser($developer->id)->lasting(3600)->onDay(Carbon::today())->create();
    });

    expectUploadedIcon(memberRow(teamActivityPayload($owner), $developer)['avatar']);
});
