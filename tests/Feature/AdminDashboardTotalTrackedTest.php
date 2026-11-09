<?php

declare(strict_types = 1);

use App\Actions\Screencasts\DeleteScreencasts;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

/**
 * @param array<string, mixed> $query
 *
 * @return array{hours: float, contributors?: int}
 */
function totalTrackedPayload(User $user, array $query = []): array
{
    $url = route('dashboard.admin', [
        'organization' => $user->currentOrganization->slug,
        ...$query,
    ]);

    $page = actingAs($user)->get($url)->viewData('page');

    /** @var array{hours: float, contributors?: int} $payload */
    $payload = actingAs($user)
        ->withHeaders([
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard/admin',
            'X-Inertia-Partial-Data'      => 'totalTracked',
        ])
        ->get($url)
        ->viewData('page')['props']['totalTracked'];

    return $payload;
}

test('the total sums the tracked hours inside the range', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->lasting(1800)->onDay(Carbon::today()->subDay())->create();
    });

    expect(totalTrackedPayload($user)['hours'])->toBe(1.5);
});

test('tracked time outside the range is excluded', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->lasting(7200)->onDay(Carbon::today()->subDays(10))->create();
    });

    expect(totalTrackedPayload($user)['hours'])->toBe(1.0)
        ->and(totalTrackedPayload($user, ['range' => 14])['hours'])->toBe(3.0);
});

test('the range includes both today and the first day of the window', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today()->subDays(6))->create();
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today()->subDays(7))->create();
    });

    expect(totalTrackedPayload($user)['hours'])->toBe(2.0);
});

test('an entry starting in the final fraction of a second of the range is included', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $startedAt = Carbon::today()->endOfDay()->startOfSecond()->addMilliseconds(400);

        TimeEntry::factory()->forUser($user->id)->create([
            'started_at'       => $startedAt,
            'ended_at'         => $startedAt->copy()->addMilliseconds(500),
            'captured_seconds' => 3600,
            'tracked_seconds'  => 3600,
        ]);
    });

    expect(totalTrackedPayload($user)['hours'])->toBe(1.0);
});

test('work spanning midnight lands in the day each part happened', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $yesterday = Carbon::today()->subDay();

        TimeEntry::factory()->forUser($user->id)->create([
            'started_at'       => $yesterday->copy()->setTime(23, 0),
            'ended_at'         => $yesterday->copy()->endOfDay(),
            'captured_seconds' => 3600,
            'tracked_seconds'  => 3600,
        ]);

        TimeEntry::factory()->forUser($user->id)->create([
            'started_at'       => Carbon::today()->startOfDay(),
            'ended_at'         => Carbon::today()->setTime(1, 0),
            'captured_seconds' => 3600,
            'tracked_seconds'  => 3600,
        ]);
    });

    expect(totalTrackedPayload($user)['hours'])->toBe(2.0);
});

test('the project filter narrows the total', function (): void {
    $user = User::factory()->withOrganization()->create();

    $projectId = $user->currentOrganization->run(function () use ($user) {
        $counted = Project::factory()->create();
        $ignored = Project::factory()->create();

        TimeEntry::factory()->forUser($user->id)->forProject($counted)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->forProject($ignored)->lasting(7200)->onDay(Carbon::today())->create();

        return $counted->id;
    });

    expect(totalTrackedPayload($user, ['project' => $projectId])['hours'])->toBe(1.0);
});

test('selecting multiple projects narrows the total to the union of those projects', function (): void {
    $user = User::factory()->withOrganization()->create();

    [$projectA, $projectB] = $user->currentOrganization->run(function () use ($user) {
        $projectA = Project::factory()->create();
        $projectB = Project::factory()->create();
        $ignored  = Project::factory()->create();

        TimeEntry::factory()->forUser($user->id)->forProject($projectA)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->forProject($projectB)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->forProject($ignored)->lasting(3600)->onDay(Carbon::today())->create();

        return [$projectA, $projectB];
    });

    expect(totalTrackedPayload($user, ['project' => [$projectA->id, $projectB->id]])['hours'])->toBe(2.0);
});

test('the person filter narrows the total', function (): void {
    $user      = User::factory()->withOrganization()->create();
    $colleague = User::factory()->create();
    $user->currentOrganization->users()->attach($colleague, ['role_id' => $user->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $user->currentOrganization->run(function () use ($user, $colleague): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($colleague->id)->lasting(7200)->onDay(Carbon::today())->create();
    });

    expect(totalTrackedPayload($user, ['person' => $colleague->id])['hours'])->toBe(2.0);
});

test('the role filter narrows the total to members holding that role', function (): void {
    $user      = User::factory()->withOrganization()->create();
    $developer = User::factory()->create();
    $user->currentOrganization->users()->attach($developer, ['role_id' => $user->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $user->currentOrganization->run(function () use ($user, $developer): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($developer->id)->lasting(1800)->onDay(Carbon::today())->create();
    });

    expect(totalTrackedPayload($user, ['role' => [DefaultOrganizationRoles::MEMBER]])['hours'])->toBe(0.5)
        ->and(totalTrackedPayload($user, ['role' => [DefaultOrganizationRoles::OWNER]])['hours'])->toBe(1.0);
});

test('filters combine so that only time matching all of them is counted', function (): void {
    $user      = User::factory()->withOrganization()->create();
    $colleague = User::factory()->create();
    $user->currentOrganization->users()->attach($colleague, ['role_id' => $user->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $projectId = $user->currentOrganization->run(function () use ($user, $colleague) {
        $project = Project::factory()->create();
        $other   = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $colleague->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        TimeEntry::factory()->forUser($colleague->id)->forProject($project)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($colleague->id)->forProject($other)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->forProject($project)->lasting(3600)->onDay(Carbon::today())->create();

        return $project->id;
    });

    expect(totalTrackedPayload($user, ['project' => $projectId, 'person' => $colleague->id])['hours'])->toBe(1.0);
});

test('a developer total counts only their own tracked time, not the team\'s', function (): void {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate  = User::factory()->create();
    $developer->currentOrganization->users()->attach($teammate, ['role_id' => $developer->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $developer->currentOrganization->run(function () use ($developer, $teammate): void {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $developer->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TimeEntry::factory()->forUser($developer->id)->forProject($project)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($teammate->id)->forProject($project)->lasting(7200)->onDay(Carbon::today())->create();
    });

    expect(totalTrackedPayload($developer))->toBe(['hours' => 1.0]);
});

test('a developer total omits the contributor count rather than reporting one', function (): void {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();

    $developer->currentOrganization->run(function () use ($developer): void {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $developer->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        TimeEntry::factory()->forUser($developer->id)->forProject($project)
            ->lasting(28800)->onDay(Carbon::today())->create();
    });

    $payload = totalTrackedPayload($developer);

    expect($payload)->toBe(['hours' => 8.0])
        ->and($payload)->not->toHaveKey('contributors');
});

test('a developer own time still counts when they were never added to the project they worked on', function (): void {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate  = User::factory()->create();
    $developer->currentOrganization->users()->attach($teammate, ['role_id' => $developer->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $developer->currentOrganization->run(function () use ($developer, $teammate): void {
        $assigned = Project::factory()->create();
        $worked   = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $assigned->organization_id, 'project_id' => $assigned->id, 'user_id' => $developer->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $worked->organization_id, 'project_id' => $worked->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TimeEntry::factory()->forUser($developer->id)->forProject($worked)
            ->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($teammate->id)->forProject($worked)
            ->lasting(7200)->onDay(Carbon::today())->create();
    });

    expect(totalTrackedPayload($developer))->toBe(['hours' => 1.0]);
});

test('a product manager total covers their own projects and every member on them', function (): void {
    $manager  = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate = User::factory()->create();
    $stranger = User::factory()->create();
    $manager->currentOrganization->users()->attach($teammate, ['role_id' => $manager->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $manager->currentOrganization->users()->attach($stranger, ['role_id' => $manager->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $manager->currentOrganization->run(function () use ($manager, $teammate, $stranger): void {
        $own       = Project::factory()->create();
        $unrelated = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $own->organization_id, 'project_id' => $own->id, 'user_id' => $manager->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $own->organization_id, 'project_id' => $own->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $unrelated->organization_id, 'project_id' => $unrelated->id, 'user_id' => $stranger->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TimeEntry::factory()->forUser($manager->id)->forProject($own)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($teammate->id)->forProject($own)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($stranger->id)->forProject($unrelated)->lasting(36000)->onDay(Carbon::today())->create();
    });

    expect(totalTrackedPayload($manager))->toBe(['hours' => 2.0, 'contributors' => 2]);
});

test('a teammate time on a project the manager does not own stays out of the manager total', function (): void {
    $manager  = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate = User::factory()->create();
    $manager->currentOrganization->users()->attach($teammate, ['role_id' => $manager->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $manager->currentOrganization->run(function () use ($manager, $teammate): void {
        $own       = Project::factory()->create();
        $elsewhere = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $own->organization_id, 'project_id' => $own->id, 'user_id' => $manager->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $own->organization_id, 'project_id' => $own->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $elsewhere->organization_id, 'project_id' => $elsewhere->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TimeEntry::factory()->forUser($teammate->id)->forProject($own)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($teammate->id)->forProject($elsewhere)->lasting(7200)->onDay(Carbon::today())->create();
    });

    expect(totalTrackedPayload($manager)['hours'])->toBe(1.0);
});

test('an owner total still spans the whole organization', function (): void {
    $owner    = User::factory()->withOrganization()->create();
    $teammate = User::factory()->create();
    $owner->currentOrganization->users()->attach($teammate, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $owner->currentOrganization->run(function () use ($teammate): void {
        TimeEntry::factory()->forUser($teammate->id)->lasting(7200)->onDay(Carbon::today())->create();
    });

    expect(totalTrackedPayload($owner))->toBe(['hours' => 2.0, 'contributors' => 1]);
});

test('a developer belonging to no project reads zero rather than the organization total', function (): void {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate  = User::factory()->create();
    $developer->currentOrganization->users()->attach($teammate, ['role_id' => $developer->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $developer->currentOrganization->run(function () use ($teammate): void {
        TimeEntry::factory()->forUser($teammate->id)->lasting(7200)->onDay(Carbon::today())->create();
    });

    expect(totalTrackedPayload($developer))->toBe(['hours' => 0.0]);
});

test('another organization tracked time never reaches the total', function (): void {
    $user  = User::factory()->withOrganization()->create();
    $other = Organization::factory()->create();

    $other->run(function (): void {
        TimeEntry::factory()->lasting(36000)->onDay(Carbon::today())->create();
    });

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
    });

    expect(totalTrackedPayload($user)['hours'])->toBe(1.0);
});

test('the contributor count counts distinct members with tracked time', function (): void {
    $user       = User::factory()->withOrganization()->create();
    $colleagues = User::factory()->count(2)->create();

    foreach ($colleagues as $colleague) {
        $user->currentOrganization->users()->attach($colleague, ['role_id' => $user->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    }

    $user->currentOrganization->run(function () use ($user, $colleagues): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();

        foreach ($colleagues as $colleague) {
            TimeEntry::factory()->forUser($colleague->id)->lasting(3600)->onDay(Carbon::today())->create();
        }
    });

    expect(totalTrackedPayload($user)['contributors'])->toBe(3);
});

test('a member with several entries counts once', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->count(4)->create();
    });

    expect(totalTrackedPayload($user)['contributors'])->toBe(1);
});

test('a member whose time falls outside the range is not a contributor', function (): void {
    $user      = User::factory()->withOrganization()->create();
    $colleague = User::factory()->create();
    $user->currentOrganization->users()->attach($colleague, ['role_id' => $user->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $user->currentOrganization->run(function () use ($user, $colleague): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($colleague->id)->lasting(3600)->onDay(Carbon::today()->subDays(20))->create();
    });

    expect(totalTrackedPayload($user)['contributors'])->toBe(1);
});

test('a member whose tracked time was entirely removed is not a contributor', function (): void {
    $user      = User::factory()->withOrganization()->create();
    $colleague = User::factory()->create();
    $user->currentOrganization->users()->attach($colleague, ['role_id' => $user->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $user->currentOrganization->run(function () use ($user, $colleague): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($colleague->id)->lasting(3600)->onDay(Carbon::today())
            ->withDiscardedIdle(3600)->create();
    });

    $payload = totalTrackedPayload($user);

    expect($payload['contributors'])->toBe(1)
        ->and($payload['hours'])->toBe(1.0);
});

test('an organization with no tracked time reads zero on both figures', function (): void {
    $user = User::factory()->withOrganization()->create();

    expect(totalTrackedPayload($user))->toBe(['hours' => 0.0, 'contributors' => 0]);
});

test('filters that match nothing read zero rather than the unfiltered total', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
    });

    expect(totalTrackedPayload($user, ['role' => [DefaultOrganizationRoles::ADMIN]]))
        ->toBe(['hours' => 0.0, 'contributors' => 0]);
});

test('the total reports the hours of record rather than what was captured', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())
            ->withDiscardedIdle(1800)->create();
    });

    expect(totalTrackedPayload($user)['hours'])->toBe(0.5);
});

test('the time of a deleted screenshot is excluded from the total', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(7200)->onDay(Carbon::today())->create();

        app(DeleteScreencasts::class)->handle($user, $user, [Screenshot::factory()->lasting(3600)->create(['time_entry_id' => $entry->id])->id]);
    });

    expect(totalTrackedPayload($user)['hours'])->toBe(1.0);
});

test('two equal sessions differ by exactly the time removed from one of them', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
    });

    $before = totalTrackedPayload($user)['hours'];

    $user->currentOrganization->run(function () use ($user): void {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();

        app(DeleteScreencasts::class)->handle($user, $user, [Screenshot::factory()->lasting(1800)->create(['time_entry_id' => $entry->id])->id]);
    });

    expect(totalTrackedPayload($user)['hours'] - $before)->toBe(0.5);
});
