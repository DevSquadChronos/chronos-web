<?php

declare(strict_types = 1);

use App\Actions\Reports\MeasurePtoDays;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * @param array<int, int> $userIds
 * @return array<int, array<string, int>>
 */
function measurePtoDays(Organization $organization, array $userIds, string $timezone = 'UTC'): array
{
    $window = DashboardWindowDTO::forDates(DashboardPeriod::Range, '2026-10-19', '2026-10-25', $timezone);

    return $organization->run(fn() => app(MeasurePtoDays::class)->handle($userIds, $window));
}

function createPto(Organization $organization, User $user, string $start, string $end): void
{
    $organization->run(fn() => TimeEntry::factory()->pto()->create([
        'user_id'    => $user->id,
        'started_at' => CarbonImmutable::parse($start, 'UTC'),
        'ended_at'   => CarbonImmutable::parse($end, 'UTC'),
    ]));
}

test('a PTO running past midnight pays each day only the time it covers', function (): void {
    ['organization' => $organization] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    createPto($organization, $alice, '2026-10-20 18:00:00', '2026-10-21 02:00:00');

    expect(measurePtoDays($organization, [$alice->id]))->toBe([$alice->id => ['2026-10-20' => 21600, '2026-10-21' => 7200]]);
});

test('the split follows midnight of the report timezone', function (): void {
    ['organization' => $organization] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    createPto($organization, $alice, '2026-10-21 00:00:00', '2026-10-21 08:00:00');

    expect(measurePtoDays($organization, [$alice->id]))->toBe([$alice->id => ['2026-10-21' => 28800]])
        ->and(measurePtoDays($organization, [$alice->id], 'America/Sao_Paulo'))->toBe([$alice->id => ['2026-10-20' => 10800, '2026-10-21' => 18000]]);
});

test('a PTO that starts before the window still pays its days inside it', function (): void {
    ['organization' => $organization] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    createPto($organization, $alice, '2026-10-18 20:00:00', '2026-10-19 04:00:00');

    expect(measurePtoDays($organization, [$alice->id]))->toBe([$alice->id => ['2026-10-19' => 14400]]);
});
