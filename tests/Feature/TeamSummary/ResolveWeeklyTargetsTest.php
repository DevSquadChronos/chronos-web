<?php

declare(strict_types = 1);

use App\Actions\TeamSummary\ResolveWeeklyTargets;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Models\MonthlyHourTarget;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * @param array<int, array<string, int>> $ptoSeconds
 * @param array<int, string> $joinedDates
 */
function weeklyTarget(Organization $organization, User $user, string $start = '2026-11-16', string $end = '2026-11-22', array $ptoSeconds = [], array $joinedDates = []): int
{
    $window = DashboardWindowDTO::forDates(DashboardPeriod::Range, $start, $end, $organization->resolvedTimezone());

    return $organization->run(fn(): int => app(ResolveWeeklyTargets::class)->handle($organization, [$user->id], $window, $ptoSeconds, $joinedDates)[$user->id]);
}

function setDefaultTarget(Organization $organization, User $user, int $minutes): void
{
    DB::table('organization_user')
        ->where('organization_id', $organization->id)
        ->where('user_id', $user->id)
        ->update(['default_target_minutes' => $minutes]);
}

test('a member without targets is expected 8h on each of the five workdays', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');

    expect(weeklyTarget($organization, $pia))->toBe(5 * 28800);
});

test('the default target per workday replaces the 8h day', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    setDefaultTarget($organization, $pia, 420);

    expect(weeklyTarget($organization, $pia))->toBe(5 * 25200);
});

test('a member without a personal target follows their work hours rounded up to the half hour', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $organization->update(['expected_weekly_hours' => 42]);
    $pia = summaryMember($organization, 'Pia Dev');

    expect(weeklyTarget($organization, $pia))->toBe(5 * 510 * 60);
});

test('a personal target is not changed by the member work hours', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    setDefaultTarget($organization, $pia, 420);
    $organization->users()->updateExistingPivot($pia->id, ['expected_weekly_hours' => 20]);

    expect(weeklyTarget($organization, $pia))->toBe(5 * 25200);
});

test('a per-workday month target overrides the default for that month', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    setDefaultTarget($organization, $pia, 420);
    $organization->run(fn() => MonthlyHourTarget::factory()->perWorkday(360)->create(['user_id' => $pia->id, 'month' => '2026-11-01']));

    expect(weeklyTarget($organization, $pia))->toBe(5 * 21600);
});

test('a month total target is spread over the workdays of its month', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    $organization->run(fn() => MonthlyHourTarget::factory()->monthTotal(120)->create(['user_id' => $pia->id, 'month' => '2026-11-01']));

    expect(weeklyTarget($organization, $pia))->toBe((int) round(5 * 120 * 3600 / 21));
});

test('a week across two months uses each day\'s own month target', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    $organization->run(fn() => MonthlyHourTarget::factory()->perWorkday(360)->create(['user_id' => $pia->id, 'month' => '2026-11-01']));
    test()->travelTo(CarbonImmutable::parse('2026-12-07 07:00:00', 'America/Sao_Paulo'));

    expect(weeklyTarget($organization, $pia, '2026-11-30', '2026-12-06'))->toBe(21600 + 4 * 28800);
});

test('a full PTO workday is not expected and weekend PTO changes nothing', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');

    expect(weeklyTarget($organization, $pia, ptoSeconds: [$pia->id => ['2026-11-18' => 28800, '2026-11-22' => 28800]]))->toBe(4 * 28800);
});

test('a partial PTO takes only its own hours off that day', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    setDefaultTarget($organization, $pia, 360);

    expect(weeklyTarget($organization, $pia, ptoSeconds: [$pia->id => ['2026-11-18' => 14400, '2026-11-19' => 28800]]))->toBe(3 * 21600 + 7200);
});

test('workdays before the member joined are not expected', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');

    expect(weeklyTarget($organization, $pia, joinedDates: [$pia->id => '2026-11-19']))->toBe(2 * 28800);
});

test('another organization\'s month target is ignored', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $pia   = summaryMember($organization, 'Pia Dev');
    $other = Organization::factory()->create();
    $other->users()->attach($pia, ['role_id' => $other->roleIdFor('member')]);
    $other->run(fn() => MonthlyHourTarget::factory()->perWorkday(60)->create(['user_id' => $pia->id, 'month' => '2026-11-01']));

    expect(weeklyTarget($organization, $pia))->toBe(5 * 28800);
});
