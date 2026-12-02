<?php

declare(strict_types = 1);

use App\Actions\ActivitySummary\SummarizeFocusRuns;
use App\Models\ActivityFocusRun;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;

/** @return list<array{string, int}> UTC start => seconds */
function focusRuns(Organization $organization, User $person, string $from = '2026-10-15 00:00:00', string $to = '2026-10-28 00:00:00'): array
{
    return $organization->run(function () use ($organization, $person, $from, $to): array {
        app(SummarizeFocusRuns::class)->handle($organization, [$person->id], CarbonImmutable::parse($from, 'UTC'), CarbonImmutable::parse($to, 'UTC'));

        return ActivityFocusRun::query()
            ->where('user_id', $person->id)
            ->orderBy('started_at')
            ->get()
            ->map(fn(ActivityFocusRun $run) => [$run->started_at->toDateTimeString(), $run->seconds])
            ->all();
    });
}

test('runs are split by an inactive sample, a gap over 90 seconds or a new session', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $person                                                 = reportsMember($organization, 'Fay Focus');
    $session                                                = baselineSession($organization, $person, $apollo);

    untrackedActivity($session, '2026-10-20 09:00', 30, 70);
    untrackedActivity($session, '2026-10-20 09:30', 1, 0);
    untrackedActivity($session, '2026-10-20 09:31', 45, 70);
    untrackedActivity($session, '2026-10-21 09:00', 20, 70);
    untrackedActivity($session, '2026-10-21 09:22', 25, 70);
    untrackedActivity(baselineSession($organization, $person, $apollo), '2026-10-21 09:47', 5, 70);

    expect(focusRuns($organization, $person))->toBe([
        ['2026-10-20 09:00:00', 30 * 60],
        ['2026-10-20 09:31:00', 45 * 60],
        ['2026-10-21 09:00:00', 20 * 60],
        ['2026-10-21 09:22:00', 25 * 60],
        ['2026-10-21 09:47:00', 5 * 60],
    ]);
});

test('rebuilding a small range keeps a run that crosses it whole, and a late sample joins two runs', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $person                                                 = reportsMember($organization, 'Fay Focus');
    $session                                                = baselineSession($organization, $person, $apollo);

    untrackedActivity($session, '2026-10-20 23:30', 20, 70);
    untrackedActivity($session, '2026-10-20 23:52', 30, 70);
    expect(focusRuns($organization, $person))->toBe([['2026-10-20 23:30:00', 20 * 60], ['2026-10-20 23:52:00', 30 * 60]]);

    untrackedActivity($session, '2026-10-20 23:50', 2, 70);

    expect(focusRuns($organization, $person, '2026-10-20 23:50:00', '2026-10-20 23:55:00'))->toBe([['2026-10-20 23:30:00', 52 * 60]]);
});
