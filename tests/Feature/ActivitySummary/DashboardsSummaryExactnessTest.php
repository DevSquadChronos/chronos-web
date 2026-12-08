<?php

declare(strict_types = 1);

use App\Actions\Dashboard\MeasureTrackedTime;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

/** @return array{owner: User, organization: Organization, apollo: Project, people: list<User>} */
function dashboardsSummaryFixture(): array
{
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $zeus                                                                      = $organization->run(fn() => Project::factory()->create(['name' => 'Zeus']));
    $ana                                                                       = reportsMember($organization, 'Ana Apollo');
    $bea                                                                       = reportsMember($organization, 'Bea Both');

    $anaSession = baselineSession($organization, $ana, $apollo);
    $beaZeus    = baselineSession($organization, $bea, $zeus);

    foreach (range(0, 25) as $offset) {
        $day = CarbonImmutable::parse('2026-10-10', 'UTC')->addDays($offset)->toDateString();

        trackActivity($anaSession, "{$day} 08:00", 70, $offset % 4 === 0 ? 0 : 45 + $offset);
        trackActivity($beaZeus, "{$day} 22:50", 40, 80 - $offset);
        untrackedActivity($anaSession, "{$day} 12:00", 15, 0);
    }

    untrackedActivity($anaSession, '2026-11-05 10:00', 60, 0);
    reportsTrack($organization, $ana, $apollo, '2026-11-05 10:00:00', 600, ['ended_at' => null]);

    test()->travelTo(CarbonImmutable::parse('2026-11-05 15:00:00', 'UTC'));

    return ['owner' => $owner, 'organization' => $organization, 'apollo' => $apollo, 'people' => [$ana, $bea]];
}

/**
 * @param array<string, mixed> $query
 * @return array<string, mixed>
 */
function adminDashboardSlot(User $viewer, string $slot, array $query = []): array
{
    $url  = route('dashboard.admin', ['organization' => $viewer->currentOrganization->slug, ...$query]);
    $page = actingAs($viewer)->get($url)->viewData('page');

    /** @var array<string, mixed> */
    return actingAs($viewer)->get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard/admin',
        'X-Inertia-Partial-Data'      => $slot,
    ])->viewData('page')['props'][$slot];
}

/** @return array<string, mixed> */
function dashboardFigures(User $owner, Organization $organization, Project $apollo, array $people): array
{
    $userIds = array_map(fn(User $person) => $person->id, $people);
    $window  = DashboardWindowDTO::forDates(DashboardPeriod::Range, '2026-10-20', '2026-11-05', 'UTC');

    return [
        'admin 7'          => adminDashboardSlot($owner, 'idleTime', ['range' => 7]),
        'admin 30'         => adminDashboardSlot($owner, 'idleTime', ['range' => 30]),
        'admin 30 project' => adminDashboardSlot($owner, 'idleTime', ['range' => 30, 'project' => [$apollo->id]]),
        'company'          => array_map(
            fn(string $slot) => companyDashboardSlot($owner, $slot, ['period' => 'range', 'start' => '2026-10-20', 'end' => '2026-11-05']),
            ['kpis' => 'kpis', 'timeAllocation' => 'timeAllocation', 'utilization' => 'utilization', 'focus' => 'focus'],
        ),
        'tracked'         => $organization->run(fn() => app(MeasureTrackedTime::class)->perPerson($userIds, $window)),
        'tracked project' => $organization->run(fn() => app(MeasureTrackedTime::class)->perPerson($userIds, $window, [$apollo->id])),
        'tracked api'     => $organization->run(fn() => app(MeasureTrackedTime::class)->perPerson($userIds, $window, includeRunning: false)),
    ];
}

test('dashboard figures from the summary equal the raw calculation', function (string $summarizedUntil): void {
    ['owner' => $owner, 'organization' => $organization, 'apollo' => $apollo, 'people' => $people] = dashboardsSummaryFixture();
    summarizeActivityUntil($organization, $summarizedUntil);
    $mark = $organization->fresh()?->activity_summarized_until;

    withoutActivitySummary($organization);
    $live = dashboardFigures($owner, $organization, $apollo, $people);

    $organization->forceFill(['activity_summarized_until' => $mark])->save();
    $summarized = dashboardFigures($owner, $organization, $apollo, $people);

    expect($summarized)->toBe($live)
        ->and($live['admin 30']['hours'])->toBeGreaterThan(0)
        ->and($live['company']['focus']['companyAverageSeconds'])->not->toBeNull();
})->with([
    'summary up to the grace period' => '2026-11-05 14:45:00',
    'summary stopping mid-day'       => '2026-11-01 13:20:00',
]);
