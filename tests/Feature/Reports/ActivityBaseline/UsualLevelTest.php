<?php

declare(strict_types = 1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Benchmark;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActivityBaselineReport;

test('the usual level comes from the 8 weeks before the period and leaves the period out', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $ana                                                 = reportsMember($organization, 'Ana');
    $session                                             = baselineSession($organization, $ana);

    trackBaseline($session, '2026-10-19', 70);
    trackActivity($session, '2026-10-19 09:00', 300, 60);

    $row = ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $ana);

    expect($row['usual'])->toBe(70)
        ->and($row['low'])->toBe(62)
        ->and($row['high'])->toBe(78)
        ->and($row['activity'])->toBe(60)
        ->and($row['vsUsual'])->toBe(-10)
        ->and(ActivityBaselineReport::periods($row))->toBe([
            ['date' => '2026-10-19', 'start' => '09:00', 'end' => '14:00', 'activity' => 60],
        ]);
});

test('activity older than 8 weeks before the period does not count', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $ana                                                 = reportsMember($organization, 'Ana');
    $session                                             = baselineSession($organization, $ana);

    trackBaseline($session, '2026-10-19', 70);
    trackActivity($session, CarbonImmutable::parse('2026-10-19')->subDays(57)->format('Y-m-d') . ' 10:00', 600, 10);

    expect(ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $ana)['usual'])->toBe(70);
});

test('a person needs 10 tracked days before the period to get a usual level', function (int $days, ?int $usual): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $bruno                                               = reportsMember($organization, 'Bruno');
    $session                                             = baselineSession($organization, $bruno);

    trackBaseline($session, '2026-10-19', 70, days: $days);
    trackActivity($session, '2026-10-19 09:00', 60, 20);

    $row = ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $bruno);

    expect($row['usual'])->toBe($usual)
        ->and($row['activity'])->toBe(20)
        ->and(count($row['flaggedPeriods']) > 0)->toBe($usual !== null);
})->with([
    'nine days, no baseline' => [9, null],
    'ten days, baseline'     => [10, 70],
]);

test('manual time without activity rows does not change the usual level', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();
    $ana                                                                        = reportsMember($organization, 'Ana');

    trackBaseline(baselineSession($organization, $ana), '2026-10-19', 70);
    userDashboardEntry($organization, $ana, CarbonImmutable::parse('2026-10-15 09:00:00', 'UTC'), 4 * 3600, [
        'project_id'           => $project->id,
        'manually_adjusted_at' => now(),
    ]);

    expect(ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $ana)['usual'])->toBe(70);
});

test('tracked days use the person\'s offset on each side of a daylight saving change', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00:00', 'UTC'));
    $ana = reportsMember($organization, 'Ana');
    $ana->update(['timezone' => 'America/New_York']);
    $session = baselineSession($organization, $ana);

    foreach (['2026-10-26', '2026-10-27', '2026-10-28', '2026-10-29', '2026-10-30', '2026-10-31', '2026-11-01', '2026-11-03', '2026-11-04'] as $day) {
        trackActivity($session, $day . ' 10:00', 10, 70, 'America/New_York');
    }

    trackActivity($session, '2026-11-02 23:30', 10, 70, 'America/New_York');

    $row = ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner, ['period' => 'range', 'start' => '2026-11-09', 'end' => '2026-11-09']), $ana);

    expect($row['usual'])->toBe(70);
});

test('a minute counts as active with mouse or keyboard, so its activity is the higher of the two (DTT-227)', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $ana                                                 = reportsMember($organization, 'Ana');
    $session                                             = baselineSession($organization, $ana);

    $minutes = fn(string $from, int $count, int $keyboard, int $mouse): array => array_map(fn(int $minute) => [
        'organization_id'           => $session->organization_id,
        'tracking_session_id'       => $session->id,
        'keyboard_activity_percent' => $keyboard,
        'mouse_activity_percent'    => $mouse,
        'captured_at'               => CarbonImmutable::parse($from)->addMinutes($minute)->format('Y-m-d H:i:s'),
        'created_at'                => now(),
        'updated_at'                => now(),
    ], range(0, $count - 1));

    foreach (range(1, 10) as $day) {
        $from = CarbonImmutable::parse('2026-10-19')->subDays($day)->format('Y-m-d') . ' 10:00';
        DB::table('activities')->insert($minutes($from, 10, 10, 80));
        trackTimeEntry($session, $from, 10);
    }

    DB::table('activities')->insert($minutes('2026-10-19 09:00', 10, 90, 20));
    trackTimeEntry($session, '2026-10-19 09:00', 10);

    $row = ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $ana);

    expect($row['usual'])->toBe(80)
        ->and($row['activity'])->toBe(90);
});

test('history the person discarded from tracked time does not count toward the usual level', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $ana                                                 = reportsMember($organization, 'Ana');
    $session                                             = baselineSession($organization, $ana);

    trackBaseline($session, '2026-10-19', 70);

    foreach (range(11, 20) as $day) {
        untrackedActivity($session, CarbonImmutable::parse('2026-10-19')->subDays($day)->format('Y-m-d') . ' 10:00', 60, 0);
    }

    expect(ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner), $ana)['usual'])->toBe(70);
});

test('a long time entry history does not slow the usual level down', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $ana                                                 = reportsMember($organization, 'Ana');
    $session                                             = baselineSession($organization, $ana);
    $projectId                                           = DB::table('tasks')->where('id', $session->task_id)->value('project_id');

    foreach (range(1, 40) as $day) {
        $from = CarbonImmutable::parse('2026-10-19')->subDays($day)->format('Y-m-d');
        untrackedActivity($session, $from . ' 09:00', 8 * 60, 70);
        trackTimeEntry($session, $from . ' 09:00', 8 * 60);
    }

    $history = CarbonImmutable::parse('2025-06-01 00:00:00');

    foreach (array_chunk(range(0, 500), 100) as $chunk) {
        DB::table('time_entries')->insert(array_map(fn(int $hour): array => [
            'organization_id'  => $session->organization_id,
            'project_id'       => $projectId,
            'task_id'          => $session->task_id,
            'user_id'          => $session->user_id,
            'started_at'       => $history->addHours($hour)->format('Y-m-d H:i:s'),
            'ended_at'         => $history->addHours($hour)->addMinutes(50)->format('Y-m-d H:i:s'),
            'captured_seconds' => 3000,
            'tracked_seconds'  => 3000,
            'created_at'       => now(),
            'updated_at'       => now(),
        ], $chunk));
    }

    summarizeActivityUntil($organization, '2026-10-19 00:00:00');

    $rows = [];
    $took = Benchmark::measure(function () use ($owner, &$rows): void {
        $rows = ActivityBaselineReport::rows($owner);
    });

    expect(ActivityBaselineReport::rowOf($rows, $ana)['usual'])->toBe(70)
        ->and($took)->toBeLessThan(1000.0);
});
