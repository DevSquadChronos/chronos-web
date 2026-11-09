<?php

declare(strict_types = 1);

use App\Actions\Screencasts\DeleteScreencasts;
use App\Enums\OrganizationPermission;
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
 * @return array{hours: float}
 */
function dailyAveragePayload(User $user, array $query = []): array
{
    $url = route('dashboard.admin', [
        'organization' => $user->currentOrganization->slug,
        ...$query,
    ]);

    $page = actingAs($user)->get($url)->viewData('page');

    /** @var array{hours: float} $payload */
    $payload = actingAs($user)
        ->withHeaders([
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard/admin',
            'X-Inertia-Partial-Data'      => 'dailyAverage',
        ])
        ->get($url)
        ->viewData('page')['props']['dailyAverage'];

    return $payload;
}

test('the average divides by the days that had work, not by the length of the range', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(6 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->lasting(4 * 3600)->onDay(Carbon::today()->subDays(3))->create();
    });

    expect(dailyAveragePayload($user)['hours'])->toBe(5.0);
});

test('the same total spread over more active days lowers the average', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        foreach ([0, 1, 2, 3] as $daysAgo) {
            TimeEntry::factory()->forUser($user->id)->lasting(2 * 3600)
                ->onDay(Carbon::today()->subDays($daysAgo))->create();
        }
    });

    expect(dailyAveragePayload($user)['hours'])->toBe(2.0);
});

test('several entries on the same day count as one active day', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->lasting(2 * 3600)->onDay(Carbon::today())->create();
    });

    expect(dailyAveragePayload($user)['hours'])->toBe(5.0);
});

test('the average re-resolves when the range changes', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->lasting(5 * 3600)->onDay(Carbon::today()->subDays(10))->create();
    });

    expect(dailyAveragePayload($user)['hours'])->toBe(1.0)
        ->and(dailyAveragePayload($user, ['range' => 14])['hours'])->toBe(3.0);
});

test('the filters narrow both the total and the count of active days', function (): void {
    $user = User::factory()->withOrganization()->create();

    $projectId = $user->currentOrganization->run(function () use ($user) {
        $counted = Project::factory()->create();
        $ignored = Project::factory()->create();

        TimeEntry::factory()->forUser($user->id)->forProject($counted)->lasting(4 * 3600)
            ->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->forProject($ignored)->lasting(2 * 3600)
            ->onDay(Carbon::today()->subDay())->create();

        return $counted->id;
    });

    expect(dailyAveragePayload($user)['hours'])->toBe(3.0)
        ->and(dailyAveragePayload($user, ['project' => $projectId])['hours'])->toBe(4.0);
});

test('a day whose only tracked time was removed is not an active day', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(4 * 3600)->onDay(Carbon::today())->create();

        $emptied = TimeEntry::factory()->forUser($user->id)->lasting(3600)
            ->onDay(Carbon::today()->subDay())->create();

        app(DeleteScreencasts::class)->handle($user, $user, [Screenshot::factory()->lasting(3600)->create(['time_entry_id' => $emptied->id])->id]);
    });

    expect(dailyAveragePayload($user)['hours'])->toBe(4.0);
});

test('the average reconciles with the total shown by the first card', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->lasting(2 * 3600)->onDay(Carbon::today()->subDay())->create();
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today()->subDays(4))->create();
    });

    $activeDays = 3;

    $url  = route('dashboard.admin', ['organization' => $user->currentOrganization->slug]);
    $page = actingAs($user)->get($url)->viewData('page');

    /** @var array{hours: float} $totalTracked */
    $totalTracked = actingAs($user)
        ->withHeaders([
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard/admin',
            'X-Inertia-Partial-Data'      => 'totalTracked',
        ])
        ->get($url)
        ->viewData('page')['props']['totalTracked'];

    expect(dailyAveragePayload($user)['hours'] * $activeDays)
        ->toEqualWithDelta($totalTracked['hours'], 0.1);
});

test('a developer average divides their own hours by their own active days', function (): void {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate  = User::factory()->create();
    $developer->currentOrganization->users()->attach($teammate, ['role_id' => $developer->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $developer->currentOrganization->run(function () use ($developer, $teammate): void {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $developer->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TimeEntry::factory()->forUser($developer->id)->forProject($project)
            ->lasting(4 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($developer->id)->forProject($project)
            ->lasting(2 * 3600)->onDay(Carbon::today()->subDay())->create();

        foreach ([0, 1, 2, 3] as $daysAgo) {
            TimeEntry::factory()->forUser($teammate->id)->forProject($project)
                ->lasting(8 * 3600)->onDay(Carbon::today()->subDays($daysAgo))->create();
        }
    });

    expect(dailyAveragePayload($developer)['hours'])->toBe(3.0);
});

test('a day the developer did not work is not an active day for them even if the team worked', function (): void {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate  = User::factory()->create();
    $developer->currentOrganization->users()->attach($teammate, ['role_id' => $developer->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $developer->currentOrganization->run(function () use ($developer, $teammate): void {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $developer->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TimeEntry::factory()->forUser($developer->id)->forProject($project)
            ->lasting(5 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($teammate->id)->forProject($project)
            ->lasting(5 * 3600)->onDay(Carbon::today()->subDays(3))->create();
    });

    expect(dailyAveragePayload($developer)['hours'])->toBe(5.0);
});

test('a product manager average spans every member on their projects', function (): void {
    $manager  = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate = User::factory()->create();
    $manager->currentOrganization->users()->attach($teammate, ['role_id' => $manager->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $manager->currentOrganization->run(function () use ($manager, $teammate): void {
        $own       = Project::factory()->create();
        $elsewhere = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $own->organization_id, 'project_id' => $own->id, 'user_id' => $manager->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $own->organization_id, 'project_id' => $own->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        TimeEntry::factory()->forUser($manager->id)->forProject($own)
            ->lasting(3 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($teammate->id)->forProject($own)
            ->lasting(3 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($teammate->id)->forProject($elsewhere)
            ->lasting(20 * 3600)->onDay(Carbon::today()->subDay())->create();
    });

    expect(dailyAveragePayload($manager)['hours'])->toBe(6.0);
});

test('an organization with no tracked time reads zero rather than dividing by zero', function (): void {
    $user = User::factory()->withOrganization()->create();

    expect(dailyAveragePayload($user))->toBe(['hours' => 0.0]);
});

test('filters that match nothing read zero rather than the unfiltered average', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
    });

    expect(dailyAveragePayload($user, ['role' => [DefaultOrganizationRoles::ADMIN]]))
        ->toBe(['hours' => 0.0]);
});

test('a range holding only entries whose time was removed reads zero', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();

        app(DeleteScreencasts::class)->handle($user, $user, [Screenshot::factory()->lasting(3600)->create(['time_entry_id' => $entry->id])->id]);
    });

    expect(dailyAveragePayload($user)['hours'])->toBe(0.0);
});
