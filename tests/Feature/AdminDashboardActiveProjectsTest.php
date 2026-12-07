<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

/**
 * @param array<string, mixed> $query
 *
 * @return array{active: int, total: int}
 */
function activeProjectsPayload(User $user, array $query = []): array
{
    $url = route('dashboard.admin', [
        'organization' => $user->currentOrganization->slug,
        ...$query,
    ]);

    $page = actingAs($user)->get($url)->viewData('page');

    /** @var array{active: int, total: int} $payload */
    $payload = actingAs($user)
        ->withHeaders([
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard/admin',
            'X-Inertia-Partial-Data'      => 'activeProjects',
        ])
        ->get($url)
        ->viewData('page')['props']['activeProjects'];

    return $payload;
}

/** @return array{slots: array<int, string>, projects: array<int, array{value: string, label: string}>, hours: float} */
function selfScopeSurfaceFor(User $user): array
{
    $url = route('dashboard.admin', ['organization' => $user->currentOrganization->slug]);

    $page = actingAs($user)->get($url)->viewData('page');

    /** @var array<int, array{value: string, label: string}> $projects */
    $projects = $page['props']['projectOptions'];

    /** @var array{hours: float} $total */
    $total = actingAs($user)
        ->withHeaders([
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard/admin',
            'X-Inertia-Partial-Data'      => 'totalTracked',
        ])
        ->get($url)
        ->viewData('page')['props']['totalTracked'];

    return [
        'slots'    => array_keys($page['deferredProps']),
        'projects' => $projects,
        'hours'    => $total['hours'],
    ];
}

test('the card counts the projects worked on against the projects the organization has', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $projects = Project::factory()->count(4)->create();

        foreach ($projects->take(2) as $project) {
            TimeEntry::factory()->forUser($user->id)->forProject($project)
                ->lasting(3600)->onDay(Carbon::today())->create();
        }
    });

    expect(activeProjectsPayload($user))->toBe(['active' => 2, 'total' => 4]);
});

test('a project whose only work falls outside the range is not active but still counts in the total', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $worked = Project::factory()->create();
        $stale  = Project::factory()->create();

        TimeEntry::factory()->forUser($user->id)->forProject($worked)
            ->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->forProject($stale)
            ->lasting(3600)->onDay(Carbon::today()->subDays(20))->create();
    });

    expect(activeProjectsPayload($user))->toBe(['active' => 1, 'total' => 2]);
});

test('several entries on one project count it once', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $project = Project::factory()->create();

        TimeEntry::factory()->forUser($user->id)->forProject($project)
            ->lasting(3600)->onDay(Carbon::today())->count(5)->create();
    });

    expect(activeProjectsPayload($user)['active'])->toBe(1);
});

test('a project whose tracked time was entirely removed is not active', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $worked  = Project::factory()->create();
        $emptied = Project::factory()->create();

        TimeEntry::factory()->forUser($user->id)->forProject($worked)
            ->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->forProject($emptied)
            ->lasting(3600)->onDay(Carbon::today())->withDiscardedIdle(3600)->create();
    });

    expect(activeProjectsPayload($user))->toBe(['active' => 1, 'total' => 2]);
});

test('widening the range can only raise the active count', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $recent = Project::factory()->create();
        $older  = Project::factory()->create();

        TimeEntry::factory()->forUser($user->id)->forProject($recent)
            ->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->forProject($older)
            ->lasting(3600)->onDay(Carbon::today()->subDays(20))->create();
    });

    expect(activeProjectsPayload($user)['active'])->toBe(1)
        ->and(activeProjectsPayload($user, ['range' => 30])['active'])->toBe(2);
});

test('an organization with a single project reads one in the total', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->forProject(Project::factory()->create())
            ->lasting(3600)->onDay(Carbon::today())->create();
    });

    expect(activeProjectsPayload($user))->toBe(['active' => 1, 'total' => 1]);
});

test('an organization with no projects and no tracked time reads zero on both figures', function (): void {
    $user = User::factory()->withOrganization()->create();

    expect(activeProjectsPayload($user))->toBe(['active' => 0, 'total' => 0]);
});

test('projects the organization has but never worked on read zero active against a real total', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(fn() => Project::factory()->count(3)->create());

    expect(activeProjectsPayload($user))->toBe(['active' => 0, 'total' => 3]);
});

test('the role filter narrows the active count to the projects that role touched', function (): void {
    $user      = User::factory()->withOrganization()->create();
    $developer = User::factory()->create();
    $user->currentOrganization->users()->attach($developer, ['role_id' => $user->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $user->currentOrganization->run(function () use ($user, $developer): void {
        $shared     = Project::factory()->create();
        $ownersOnly = Project::factory()->create();

        TimeEntry::factory()->forUser($developer->id)->forProject($shared)
            ->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->forProject($ownersOnly)
            ->lasting(3600)->onDay(Carbon::today())->create();
    });

    expect(activeProjectsPayload($user)['active'])->toBe(2)
        ->and(activeProjectsPayload($user, ['role' => [DefaultOrganizationRoles::MEMBER]])['active'])->toBe(1);
});

test('the person filter narrows the active count to that person projects', function (): void {
    $user      = User::factory()->withOrganization()->create();
    $colleague = User::factory()->create();
    $user->currentOrganization->users()->attach($colleague, ['role_id' => $user->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $user->currentOrganization->run(function () use ($user, $colleague): void {
        $mine   = Project::factory()->create();
        $theirs = Project::factory()->create();

        TimeEntry::factory()->forUser($user->id)->forProject($mine)
            ->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($colleague->id)->forProject($theirs)
            ->lasting(3600)->onDay(Carbon::today())->create();
    });

    expect(activeProjectsPayload($user, ['person' => $colleague->id])['active'])->toBe(1);
});

test('a filter matching nobody reads zero active rather than the unfiltered count', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->forProject(Project::factory()->create())
            ->lasting(3600)->onDay(Carbon::today())->create();
    });

    expect(activeProjectsPayload($user, ['role' => [DefaultOrganizationRoles::ADMIN]])['active'])->toBe(0);
});

test('selecting a project reads one when it has tracked time in range and zero when it does not', function (): void {
    $user = User::factory()->withOrganization()->create();

    [$workedId, $idleId] = $user->currentOrganization->run(function () use ($user) {
        $worked = Project::factory()->create();
        $idle   = Project::factory()->create();

        TimeEntry::factory()->forUser($user->id)->forProject($worked)
            ->lasting(3600)->onDay(Carbon::today())->create();

        return [$worked->id, $idle->id];
    });

    expect(activeProjectsPayload($user, ['project' => $workedId])['active'])->toBe(1)
        ->and(activeProjectsPayload($user, ['project' => $idleId])['active'])->toBe(0);
});

test('the organization total is the same under every filter', function (): void {
    $user      = User::factory()->withOrganization()->create();
    $colleague = User::factory()->create();
    $user->currentOrganization->users()->attach($colleague, ['role_id' => $user->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $projectId = $user->currentOrganization->run(function () use ($user, $colleague) {
        $projects = Project::factory()->count(4)->create();

        TimeEntry::factory()->forUser($user->id)->forProject($projects[0])
            ->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($colleague->id)->forProject($projects[1])
            ->lasting(3600)->onDay(Carbon::today())->create();

        return $projects[0]->id;
    });

    $queries = [
        [],
        ['range'   => 30],
        ['project' => $projectId],
        ['person'  => $colleague->id],
        ['role'    => [DefaultOrganizationRoles::MEMBER]],
        ['role'    => [DefaultOrganizationRoles::ADMIN]],
        ['project' => $projectId, 'person' => $colleague->id],
    ];

    foreach ($queries as $query) {
        expect(activeProjectsPayload($user, $query)['total'])->toBe(4);
    }
});

test('an archived project with tracked time counts as active but not in the organization total', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $live     = Project::factory()->count(3)->create();
        $archived = Project::factory()->archived()->create();

        foreach ([$live[0], $live[1], $archived] as $project) {
            TimeEntry::factory()->forUser($user->id)->forProject($project)
                ->lasting(3600)->onDay(Carbon::today())->create();
        }
    });

    expect(activeProjectsPayload($user))->toBe(['active' => 3, 'total' => 3]);
});

test('an archived project with no tracked time in range appears in neither figure', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $live = Project::factory()->create();
        Project::factory()->archived()->create();

        TimeEntry::factory()->forUser($user->id)->forProject($live)
            ->lasting(3600)->onDay(Carbon::today())->create();
    });

    expect(activeProjectsPayload($user))->toBe(['active' => 1, 'total' => 1]);
});

test('the active count is reported unclamped when it exceeds the organization total', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        foreach (Project::factory()->count(2)->archived()->create() as $project) {
            TimeEntry::factory()->forUser($user->id)->forProject($project)
                ->lasting(3600)->onDay(Carbon::today())->create();
        }
    });

    expect(activeProjectsPayload($user))->toBe(['active' => 2, 'total' => 0]);
});

test('a developer is denied the active projects figure and sees only their own projects', function (): void {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate  = User::factory()->create();
    $developer->currentOrganization->users()->attach($teammate, ['role_id' => $developer->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $developer->currentOrganization->run(function () use ($developer, $teammate): void {
        $mine   = Project::factory()->count(2)->create();
        $theirs = Project::factory()->count(3)->create();

        foreach ($mine as $project) {
            DB::table('project_user')->insert([
                'organization_id' => $project->organization_id,
                'project_id'      => $project->id,
                'user_id'         => $developer->id,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
        }

        TimeEntry::factory()->forUser($developer->id)->forProject($mine[0])
            ->lasting(3600)->onDay(Carbon::today())->create();

        foreach ($theirs as $project) {
            TimeEntry::factory()->forUser($teammate->id)->forProject($project)
                ->lasting(3600)->onDay(Carbon::today())->create();
        }
    });

    $surface = selfScopeSurfaceFor($developer);

    expect($surface['slots'])->not->toContain('activeProjects')
        ->and($surface['projects'])->toHaveCount(2);
});

test('a teammate work on a developer own project is neither counted nor exposed to them', function (): void {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate  = User::factory()->create();
    $developer->currentOrganization->users()->attach($teammate, ['role_id' => $developer->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $developer->currentOrganization->run(function () use ($developer, $teammate): void {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $developer->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TimeEntry::factory()->forUser($teammate->id)->forProject($project)
            ->lasting(3600)->onDay(Carbon::today())->create();
    });

    $surface = selfScopeSurfaceFor($developer);

    expect($surface['slots'])->not->toContain('activeProjects')
        ->and($surface['hours'])->toBe(0.0);
});

test('a product manager counts their own projects and the work every member did on them', function (): void {
    $manager  = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate = User::factory()->create();
    $manager->currentOrganization->users()->attach($teammate, ['role_id' => $manager->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $manager->currentOrganization->run(function () use ($manager, $teammate): void {
        $own       = Project::factory()->count(3)->create();
        $elsewhere = Project::factory()->count(2)->create();

        foreach ($own as $project) {
            DB::table('project_user')->insert([
                ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $manager->id, 'created_at' => now(), 'updated_at' => now()],
                ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
            ]);
        }

        TimeEntry::factory()->forUser($teammate->id)->forProject($own[0])
            ->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($manager->id)->forProject($own[1])
            ->lasting(3600)->onDay(Carbon::today())->create();

        foreach ($elsewhere as $project) {
            TimeEntry::factory()->forProject($project)->lasting(3600)->onDay(Carbon::today())->create();
        }
    });

    expect(activeProjectsPayload($manager))->toBe(['active' => 2, 'total' => 3]);
});

test('an owner still counts against every project the organization has', function (): void {
    $owner    = User::factory()->withOrganization()->create();
    $teammate = User::factory()->create();
    $owner->currentOrganization->users()->attach($teammate, ['role_id' => $owner->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $owner->currentOrganization->run(function () use ($teammate): void {
        $projects = Project::factory()->count(4)->create();

        TimeEntry::factory()->forUser($teammate->id)->forProject($projects[0])
            ->lasting(3600)->onDay(Carbon::today())->create();
    });

    expect(activeProjectsPayload($owner))->toBe(['active' => 1, 'total' => 4]);
});

test('a developer on no project is denied the figure rather than shown the organization count', function (): void {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate  = User::factory()->create();
    $developer->currentOrganization->users()->attach($teammate, ['role_id' => $developer->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $developer->currentOrganization->run(function () use ($teammate): void {
        foreach (Project::factory()->count(3)->create() as $project) {
            TimeEntry::factory()->forUser($teammate->id)->forProject($project)
                ->lasting(3600)->onDay(Carbon::today())->create();
        }
    });

    $surface = selfScopeSurfaceFor($developer);

    expect($surface['slots'])->not->toContain('activeProjects')
        ->and($surface['projects'])->toBeEmpty()
        ->and($surface['hours'])->toBe(0.0);
});

test('another organization projects and tracked time never reach either figure', function (): void {
    $user  = User::factory()->withOrganization()->create();
    $other = Organization::factory()->create();

    $other->run(function (): void {
        foreach (Project::factory()->count(5)->create() as $project) {
            TimeEntry::factory()->forProject($project)->lasting(3600)->onDay(Carbon::today())->create();
        }
    });

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->forProject(Project::factory()->create())
            ->lasting(3600)->onDay(Carbon::today())->create();
    });

    expect(activeProjectsPayload($user))->toBe(['active' => 1, 'total' => 1]);
});
