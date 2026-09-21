<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/**
 * @return array{count: int, online: int}
 */
function teamMembersPayload(User $user): array
{
    $url = route('dashboard.index', ['organization' => $user->currentOrganization->slug]);

    actingAs($user);

    $page = get($url)->viewData('page');

    /** @var array{count: int, online: int} $payload */
    $payload = get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard',
        'X-Inertia-Partial-Data'      => 'teamMembers',
    ])->viewData('page')['props']['teamMembers'];

    return $payload;
}

/** @return array{slots: array<int, string>} */
function teamMembersSurfaceFor(User $user): array
{
    $url = route('dashboard.index', ['organization' => $user->currentOrganization->slug]);

    $page = actingAs($user)->get($url)->viewData('page');

    return ['slots' => array_keys($page['deferredProps'])];
}

test('the count is every active member of the organization', function () {
    $owner = User::factory()->withOrganization()->create();
    User::factory()->count(3)->create()->each(
        fn(User $member) => $owner->currentOrganization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER])
    );

    expect(teamMembersPayload($owner)['count'])->toBe(4);
});

test('a deactivated member is not counted', function () {
    $owner  = User::factory()->withOrganization()->create();
    $member = User::factory()->create();
    $owner->currentOrganization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);
    $owner->currentOrganization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    expect(teamMembersPayload($owner)['count'])->toBe(1);
});

test('a member whose latest session ended within the last 15 minutes counts as online', function () {
    $owner  = User::factory()->withOrganization()->create();
    $member = User::factory()->create();
    $owner->currentOrganization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    $owner->currentOrganization->run(function () use ($member) {
        TimeEntry::factory()->forUser($member->id)->create([
            'started_at' => Carbon::now()->subMinutes(20),
            'ended_at'   => Carbon::now()->subMinutes(5),
        ]);
    });

    expect(teamMembersPayload($owner)['online'])->toBe(1);
});

test('a member whose latest session ended more than 15 minutes ago does not count as online', function () {
    $owner  = User::factory()->withOrganization()->create();
    $member = User::factory()->create();
    $owner->currentOrganization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    $owner->currentOrganization->run(function () use ($member) {
        TimeEntry::factory()->forUser($member->id)->create([
            'started_at' => Carbon::now()->subMinutes(40),
            'ended_at'   => Carbon::now()->subMinutes(20),
        ]);
    });

    expect(teamMembersPayload($owner)['online'])->toBe(0);
});

test('a member with several recent sessions counts once', function () {
    $owner  = User::factory()->withOrganization()->create();
    $member = User::factory()->create();
    $owner->currentOrganization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    $owner->currentOrganization->run(function () use ($member) {
        TimeEntry::factory()->forUser($member->id)->count(3)->create([
            'started_at' => Carbon::now()->subMinutes(10),
            'ended_at'   => Carbon::now()->subMinutes(2),
        ]);
    });

    expect(teamMembersPayload($owner)['online'])->toBe(1);
});

test('online is not affected by the selected date range', function () {
    $owner  = User::factory()->withOrganization()->create();
    $member = User::factory()->create();
    $owner->currentOrganization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    $owner->currentOrganization->run(function () use ($member) {
        TimeEntry::factory()->forUser($member->id)->create([
            'started_at' => Carbon::now()->subMinutes(10),
            'ended_at'   => Carbon::now()->subMinutes(2),
        ]);
    });

    $url = route('dashboard.index', [
        'organization' => $owner->currentOrganization->slug,
        'range'        => 30,
    ]);

    actingAs($owner);
    $page = get($url)->viewData('page');

    /** @var array{count: int, online: int} $payload */
    $payload = get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard',
        'X-Inertia-Partial-Data'      => 'teamMembers',
    ])->viewData('page')['props']['teamMembers'];

    expect($payload['online'])->toBe(1);
});

test('a product manager count and online figure are scoped to their own team', function () {
    $manager  = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();
    $teammate = User::factory()->create();
    $outsider = User::factory()->create();
    $manager->currentOrganization->users()->attach($teammate, ['role' => DefaultOrganizationRoles::MEMBER]);
    $manager->currentOrganization->users()->attach($outsider, ['role' => DefaultOrganizationRoles::MEMBER]);

    $manager->currentOrganization->run(function () use ($manager, $teammate, $outsider) {
        $own       = Project::factory()->create();
        $unrelated = Project::factory()->create();

        DB::table('project_user')->insert([
            ['project_id' => $own->id, 'user_id' => $manager->id, 'created_at' => now(), 'updated_at' => now()],
            ['project_id' => $own->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
            ['project_id' => $unrelated->id, 'user_id' => $outsider->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TimeEntry::factory()->forUser($outsider->id)->forProject($unrelated)->create([
            'started_at' => Carbon::now()->subMinutes(10),
            'ended_at'   => Carbon::now()->subMinutes(2),
        ]);
    });

    $payload = teamMembersPayload($manager);

    expect($payload['count'])->toBe(2)
        ->and($payload['online'])->toBe(0);
});

test('a developer is denied the team members figure', function () {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();

    expect(teamMembersSurfaceFor($developer)['slots'])->not->toContain('teamMembers');
});

test('another organization members never reach the count', function () {
    $owner = User::factory()->withOrganization()->create();
    $other = Organization::factory()->create();

    User::factory()->count(5)->create()->each(
        fn(User $member) => $other->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER])
    );

    expect(teamMembersPayload($owner)['count'])->toBe(1);
});
