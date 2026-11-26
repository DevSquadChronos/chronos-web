<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;

/** @return array{owner: User, organization: Organization, apollo: Project, zeus: Project} */
function summaryExactnessFixture(): array
{
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $zeus                                                                      = $organization->run(fn() => Project::factory()->create(['name' => 'Zeus']));

    $ana = reportsMember($organization, 'Ana Apollo');
    $bea = reportsMember($organization, 'Bea Both');
    $cai = reportsMember($organization, 'Cai Current');

    $anaSession = baselineSession($organization, $ana, $apollo);
    $beaApollo  = baselineSession($organization, $bea, $apollo);
    $beaZeus    = baselineSession($organization, $bea, $zeus);
    $caiSession = baselineSession($organization, $cai, $apollo);

    foreach (range(0, 20) as $offset) {
        $day = CarbonImmutable::parse('2026-10-16', 'UTC')->addDays($offset)->toDateString();

        trackActivity($anaSession, "{$day} 05:40", 50, 40 + $offset % 37);
        trackActivity($beaZeus, "{$day} 17:50", 25, 90 - $offset % 41);
        untrackedActivity($caiSession, "{$day} 23:30", 20, $offset % 3 === 0 ? 0 : 55);
    }

    trackActivity($anaSession, '2026-09-25 10:00', 60, 71);
    trackActivity($beaApollo, '2026-09-26 10:00', 60, 33);

    untrackedActivity($beaApollo, '2026-10-22 13:00', 30, 64);
    reportsTrack($organization, $bea, $zeus, '2026-10-22 13:00:00', 1800);

    reportsPto($organization, $cai, '2026-10-27 09:00:00');

    test()->travelTo(CarbonImmutable::parse('2026-11-05 15:00:00', 'UTC'));

    untrackedActivity($caiSession, '2026-11-05 11:00', 90, 58);
    reportsTrack($organization, $cai, $apollo, '2026-11-05 11:00:00', 600, ['ended_at' => null]);
    trackActivity($anaSession, '2026-11-05 08:00', 45, 66);

    return ['owner' => $owner, 'organization' => $organization, 'apollo' => $apollo, 'zeus' => $zeus];
}

/**
 * @param array<string, mixed> $query
 * @return array{overview: array<string, mixed>, baseline: array<int, mixed>}
 */
function reportsWithAndWithoutSummary(User $viewer, Organization $organization, array $query): array
{
    $summarizedUntil = $organization->fresh()?->activity_summarized_until;

    withoutActivitySummary($organization);
    $live = ['overview' => reportsOverview($viewer, $query), 'baseline' => reportsSlot($viewer, 'baseline', [...$query, 'tab' => 'activity-baseline'])];

    $organization->forceFill(['activity_summarized_until' => $summarizedUntil])->save();
    $summarized = ['overview' => reportsOverview($viewer, $query), 'baseline' => reportsSlot($viewer, 'baseline', [...$query, 'tab' => 'activity-baseline'])];

    return [$live, $summarized];
}

test('every report figure from the summary equals the raw calculation in any viewer timezone', function (string $timezone, string $summarizedUntil): void {
    ['owner' => $owner, 'organization' => $organization, 'apollo' => $apollo] = summaryExactnessFixture();
    summarizeActivityUntil($organization, $summarizedUntil);
    $owner->update(['timezone' => $timezone]);

    foreach ([
        ['period' => 'range', 'start' => '2026-10-22', 'end' => '2026-11-05'],
        ['period' => 'range', 'start' => '2026-10-22', 'end' => '2026-11-05', 'project' => [$apollo->id]],
        ['period' => 'this-week'],
    ] as $query) {
        [$live, $summarized] = reportsWithAndWithoutSummary($owner, $organization, $query);

        expect($summarized)->toBe($live)
            ->and($live['overview']['people'])->not->toBeEmpty();
    }
})->with([
    'UTC'             => 'UTC',
    'Denver (DST)'    => 'America/Denver',
    'Kolkata +5:30'   => 'Asia/Kolkata',
    'Kathmandu +5:45' => 'Asia/Kathmandu',
])->with([
    'summary up to the grace period' => '2026-11-05 14:45:00',
    'summary stopping mid-day'       => '2026-11-03 07:35:00',
]);

test('a manager\'s visible projects read the same from the summary', function (): void {
    ['manager' => $manager, 'organization' => $organization, 'shared' => $shared, 'other' => $other] = reportsManagerOrganization();
    $alice                                                                                           = User::query()->where('name', 'Alice Peer')->firstOrFail();

    trackActivity(baselineSession($organization, $alice, $shared), '2026-10-20 09:00', 60, 61);
    trackActivity(baselineSession($organization, $alice, $other), '2026-10-21 09:00', 60, 22);
    untrackedActivity(baselineSession($organization, $alice, $shared), '2026-10-21 09:00', 60, 47);
    reportsTrack($organization, $alice, $other, '2026-10-21 09:00:00', 3600);
    trackActivity(baselineSession($organization, $alice, $shared), '2026-09-20 09:00', 60, 70);
    summarizeActivityUntil($organization, '2026-10-29 14:45:00');

    [$live, $summarized] = reportsWithAndWithoutSummary($manager, $organization, ['period' => 'last-week']);

    expect($summarized)->toBe($live)
        ->and($live['overview']['people'])->not->toBeEmpty();
});

test('summarized past time is read from the summary, not from the raw samples', function (): void {
    ['owner' => $owner, 'organization' => $organization] = summaryExactnessFixture();
    summarizeActivityUntil($organization, '2026-11-05 14:45:00');
    $query = ['period' => 'range', 'start' => '2026-10-22', 'end' => '2026-11-05'];

    $before = reportsOverview($owner, $query);
    $organization->run(function () use ($organization): void {
        DB::table('activity_slots')->where('organization_id', $organization->id)->update(['activity_sum' => 0]);
        DB::table('activity_hours')->where('organization_id', $organization->id)->update(['activity_sum' => 0]);
    });
    $after = reportsOverview($owner, $query);

    expect($after['totals']['activityPercent'])->not->toBe($before['totals']['activityPercent']);
});
