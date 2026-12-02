<?php

declare(strict_types = 1);

use App\Enums\PtoRequestStatus;
use App\Models\PtoRequest;
use App\Models\User;

use function Pest\Laravel\actingAs;

/**
 * @param array<string, mixed> $query
 * @return array{rows: array<int, array<string, mixed>>, totals: array<string, int>}
 */
function paidTimeOffReport(User $viewer, array $query = []): array
{
    /** @var array{rows: array<int, array<string, mixed>>, totals: array<string, int>} $report */
    $report = reportsSlot($viewer, 'paidTimeOff', ['tab' => 'paid-time-off', ...$query]);

    return $report;
}

test('it sums each person with paid time off and counts their requests', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $bob   = reportsMember($organization, 'Bob Dev');
    reportsMember($organization, 'Cara Dev');

    $approved = reportsPto($organization, $alice, '2026-10-20 09:00:00');
    $organization->run(fn() => PtoRequest::factory()->approved()->create([
        'user_id'       => $alice->id,
        'date'          => '2026-10-20',
        'status'        => PtoRequestStatus::Approved,
        'time_entry_id' => $approved->id,
    ]));
    reportsPto($organization, $alice, '2026-10-21 09:00:00');
    reportsPto($organization, $bob, '2026-10-22 09:00:00');

    $report = paidTimeOffReport($owner);

    expect(array_map(fn(array $row) => [$row['name'], $row['requests'], $row['seconds']], $report['rows']))->toBe([
        ['Alice Dev', 2, 16 * 3600],
        ['Bob Dev', 1, 8 * 3600],
    ])->and($report['totals'])->toBe(['seconds' => 24 * 3600, 'requests' => 3, 'people' => 2]);
});

test('it groups consecutive days into periods per person', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    foreach (['2026-10-24', '2026-10-20', '2026-10-21', '2026-10-22'] as $day) {
        reportsPto($organization, $alice, "{$day} 09:00:00");
    }

    $periods = paidTimeOffReport($owner)['rows'][0]['periods'];

    expect($periods)->toBe([
        ['from' => '2026-10-20', 'to' => '2026-10-22', 'requests' => 3, 'seconds' => 24 * 3600],
        ['from' => '2026-10-24', 'to' => '2026-10-24', 'requests' => 1, 'seconds' => 8 * 3600],
    ]);
});

test('it ignores tracked time, other periods and people outside the filters', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $bob   = reportsMember($organization, 'Bob Dev');

    reportsTrack($organization, $alice, $project, '2026-10-21 09:00:00', 8 * 3600);
    reportsPto($organization, $alice, '2026-10-21 09:00:00');
    reportsPto($organization, $alice, '2026-09-01 09:00:00');
    reportsPto($organization, $bob, '2026-10-22 09:00:00');

    $report = paidTimeOffReport($owner, ['person' => [$alice->id]]);

    expect($report['rows'])->toHaveCount(1)
        ->and($report['rows'][0]['name'])->toBe('Alice Dev')
        ->and($report['rows'][0]['requests'])->toBe(1);
});

test('it is empty when nobody has paid time off', function (): void {
    ['owner' => $owner] = reportsOrganization();

    expect(paidTimeOffReport($owner))->toBe(['rows' => [], 'totals' => ['seconds' => 0, 'requests' => 0, 'people' => 0]]);
});

test('a member without report access cannot load it', function (): void {
    ['organization' => $organization] = reportsOrganization();

    actingAs(reportsMember($organization, 'Mia Member'))
        ->get(reportsUrl($organization, ['tab' => 'paid-time-off']))
        ->assertForbidden();
});
