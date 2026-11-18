<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

/**
 * @param array<string, mixed> $query
 *
 * @return array<int, array{key: string, label: string, hours: float, percentage: int}>
 */
function timeByProjectPayload(User $user, array $query = []): array
{
    $url = route('dashboard.admin', [
        'organization' => $user->currentOrganization->slug,
        ...$query,
    ]);

    $page = actingAs($user)->get($url)->viewData('page');

    /** @var array<int, array{key: string, label: string, hours: float, percentage: int}> $payload */
    $payload = actingAs($user)
        ->withHeaders([
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard/admin',
            'X-Inertia-Partial-Data'      => 'timeByProject',
        ])
        ->get($url)
        ->viewData('page')['props']['timeByProject'];

    return $payload;
}

/**
 * @param array<string, mixed> $query
 *
 * @return array<int, array{key: string, label: string, hours: float, percentage: int}>
 */
function timeByProjectAllPayload(User $user, array $query = []): array
{
    $url = route('dashboard.admin', [
        'organization' => $user->currentOrganization->slug,
        ...$query,
    ]);

    $page = actingAs($user)->get($url)->viewData('page');

    /** @var array<int, array{key: string, label: string, hours: float, percentage: int}> $payload */
    $payload = actingAs($user)
        ->withHeaders([
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard/admin',
            'X-Inertia-Partial-Data'      => 'timeByProjectAll',
        ])
        ->get($url)
        ->viewData('page')['props']['timeByProjectAll'];

    return $payload;
}

test('the on-demand full payload is not sent on the initial page load', function (): void {
    $user = User::factory()->withOrganization()->create();

    $page = actingAs($user)
        ->get(route('dashboard.admin', ['organization' => $user->currentOrganization->slug]))
        ->viewData('page');

    expect($page['props'])->not->toHaveKey('timeByProjectAll');
});

test('the on-demand full payload includes every project, without the top-5/other cap', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        foreach (range(1, 7) as $index) {
            $project = Project::factory()->create(['name' => "Project {$index}"]);
            TimeEntry::factory()->forUser($user->id)->forProject($project)
                ->lasting((8 - $index) * 600)->create();
        }
    });

    $payload = timeByProjectAllPayload($user);

    expect($payload)->toHaveCount(7)
        ->and(collect($payload)->pluck('key'))->not->toContain('other');
});

test('the payload is empty when no project has tracked time in range', function (): void {
    $user = User::factory()->withOrganization()->create();

    expect(timeByProjectPayload($user))->toBeEmpty();
});

test('a single project with tracked time is the whole payload at one hundred percent', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(2 * 3600)->create();
    });

    $payload = timeByProjectPayload($user);

    expect($payload)->toHaveCount(1)
        ->and($payload[0]['hours'])->toBe(2.0)
        ->and($payload[0]['percentage'])->toBe(100);
});

test('projects are ordered from the most to the least tracked time', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $biggest  = Project::factory()->create(['name' => 'Biggest']);
        $smallest = Project::factory()->create(['name' => 'Smallest']);

        TimeEntry::factory()->forUser($user->id)->forProject($smallest)->lasting(3600)->create();
        TimeEntry::factory()->forUser($user->id)->forProject($biggest)->lasting(5 * 3600)->create();
    });

    $labels = collect(timeByProjectPayload($user))->pluck('label')->all();

    expect($labels)->toBe(['Biggest', 'Smallest']);
});

test('projects tied on tracked time are ordered alphabetically by name', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $zebra = Project::factory()->create(['name' => 'Zebra']);
        $alpha = Project::factory()->create(['name' => 'Alpha']);

        TimeEntry::factory()->forUser($user->id)->forProject($zebra)->lasting(3600)->create();
        TimeEntry::factory()->forUser($user->id)->forProject($alpha)->lasting(3600)->create();
    });

    $labels = collect(timeByProjectPayload($user))->pluck('label')->all();

    expect($labels)->toBe(['Alpha', 'Zebra']);
});

test('the project filter narrows the payload to that project only', function (): void {
    $user = User::factory()->withOrganization()->create();

    $projectId = $user->currentOrganization->run(function () use ($user) {
        $counted = Project::factory()->create();
        $ignored = Project::factory()->create();

        TimeEntry::factory()->forUser($user->id)->forProject($counted)->lasting(3 * 3600)->create();
        TimeEntry::factory()->forUser($user->id)->forProject($ignored)->lasting(2 * 3600)->create();

        return $counted->id;
    });

    $payload = timeByProjectPayload($user, ['project' => $projectId]);

    expect($payload)->toHaveCount(1)
        ->and($payload[0]['hours'])->toBe(3.0)
        ->and($payload[0]['percentage'])->toBe(100);
});

test('selecting multiple projects narrows the payload to the union of those projects', function (): void {
    $user = User::factory()->withOrganization()->create();

    [$projectA, $projectB] = $user->currentOrganization->run(function () use ($user) {
        $projectA = Project::factory()->create();
        $projectB = Project::factory()->create();
        $ignored  = Project::factory()->create();

        TimeEntry::factory()->forUser($user->id)->forProject($projectA)->lasting(3600)->create();
        TimeEntry::factory()->forUser($user->id)->forProject($projectB)->lasting(3600)->create();
        TimeEntry::factory()->forUser($user->id)->forProject($ignored)->lasting(3600)->create();

        return [$projectA, $projectB];
    });

    $payload = timeByProjectPayload($user, ['project' => [$projectA->id, $projectB->id]]);

    expect($payload)->toHaveCount(2)
        ->and(collect($payload)->sum('hours'))->toBe(2.0);
});

test('the role filter narrows totals to members holding that role', function (): void {
    $user      = User::factory()->withOrganization()->create();
    $developer = User::factory()->create();
    $user->currentOrganization->users()->attach($developer, ['role_id' => $user->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $user->currentOrganization->run(function () use ($user, $developer): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->create();
        TimeEntry::factory()->forUser($developer->id)->lasting(1800)->create();
    });

    $payload = timeByProjectPayload($user, ['role' => [DefaultOrganizationRoles::MEMBER]]);

    expect($payload)->toHaveCount(1)
        ->and($payload[0]['hours'])->toBe(0.5);
});

test('an archived project with tracked time in range still appears in the payload', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $archived = Project::factory()->archived()->create(['name' => 'Sunset Project']);

        TimeEntry::factory()->forUser($user->id)->forProject($archived)->lasting(3600)->create();
    });

    $payload = timeByProjectPayload($user);

    expect($payload)->toHaveCount(1)
        ->and($payload[0]['label'])->toBe('Sunset Project');
});

test('exactly five projects with tracked time appear individually without an other segment', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        foreach (range(1, 5) as $index) {
            $project = Project::factory()->create(['name' => "Project {$index}"]);
            TimeEntry::factory()->forUser($user->id)->forProject($project)->lasting($index * 600)->create();
        }
    });

    $payload = timeByProjectPayload($user);

    expect($payload)->toHaveCount(5)
        ->and(collect($payload)->pluck('key'))->not->toContain('other');
});

test('more than five projects collapse the rest into a trailing other segment', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        foreach (range(1, 7) as $index) {
            $project = Project::factory()->create(['name' => "Project {$index}"]);
            // Descending seconds so "Project 1".."Project 5" rank in the top 5.
            TimeEntry::factory()->forUser($user->id)->forProject($project)
                ->lasting((8 - $index) * 600)->create();
        }
    });

    $payload = timeByProjectPayload($user);

    expect($payload)->toHaveCount(6)
        ->and(collect($payload)->pluck('key')->take(5)->all())
        ->not->toContain('other')
        ->and($payload[5]['key'])->toBe('other')
        ->and($payload[5]['label'])->toBe('Other')
        ->and($payload[5]['hours'])->toBe(0.5);
});

test('a tie at the boundary between the fifth and sixth project is broken alphabetically', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        foreach (['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo'] as $name) {
            $project = Project::factory()->create(['name' => $name]);
            TimeEntry::factory()->forUser($user->id)->forProject($project)->lasting(2 * 3600)->create();
        }

        // Tied with "Echo" (both 2h) but excluded from the top 5 alphabetically.
        $foxtrot = Project::factory()->create(['name' => 'Foxtrot']);
        TimeEntry::factory()->forUser($user->id)->forProject($foxtrot)->lasting(2 * 3600)->create();
    });

    $payload          = timeByProjectPayload($user);
    $individualLabels = collect($payload)->pluck('label')->take(5)->all();

    expect($individualLabels)->toBe(['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo'])
        ->and($payload[5]['key'])->toBe('other')
        ->and($payload[5]['hours'])->toBe(2.0);
});

test('a pto entry without a project is listed as pto', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-15 18:00:00', 'UTC'));

    $user = User::factory()->withOrganization()->create(['timezone' => 'UTC']);

    $user->currentOrganization->run(fn() => TimeEntry::factory()->pto()->forUser($user->id)->create([
        'started_at' => CarbonImmutable::parse('2026-09-15T06:00:00Z'),
        'ended_at'   => CarbonImmutable::parse('2026-09-15T14:00:00Z'),
    ]));

    expect(timeByProjectPayload($user))->toBe([
        ['key' => '0', 'label' => 'PTO', 'hours' => 8.0, 'percentage' => 100],
    ]);
});
