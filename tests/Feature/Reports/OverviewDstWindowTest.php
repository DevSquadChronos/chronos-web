<?php

declare(strict_types = 1);

use Carbon\CarbonImmutable;

test('a window crossing a DST change buckets time and activity into the local day', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();
    $this->travelTo(CarbonImmutable::parse('2026-11-05 15:00:00', 'UTC'));
    $owner->update(['timezone' => 'America/Denver']);

    $person  = reportsMember($organization, 'Dana Denver');
    $session = reportsSession($organization, $person, $project);

    // 2026-11-02 06:30 UTC is 2026-11-01 23:30 in Denver (MST, after the change).
    reportsTrack($organization, $person, $project, '2026-11-02 06:30:00', 1800);
    reportsSamples($organization, $session, '2026-11-02 06:30:00', mouse: 40, count: 5);
    reportsTrack($organization, $person, $project, '2026-11-02 15:00:00', 3600);
    reportsSamples($organization, $session, '2026-11-02 15:00:00', mouse: 80, count: 5);

    $overview = reportsOverview($owner, ['period' => 'range', 'start' => '2026-10-31', 'end' => '2026-11-02']);
    $dana     = reportsOverviewPeople($overview)['Dana Denver'];

    expect(array_column($overview['days'], 'date'))->toBe(['2026-10-31', '2026-11-01', '2026-11-02'])
        ->and(array_column($dana['days'], 'seconds'))->toBe([0, 1800, 3600])
        ->and($dana['activityPercent'])->toBe(67);
});
