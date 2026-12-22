<?php

declare(strict_types = 1);

use App\Actions\TeamSummary\BuildWeeklyTeamSummary;
use App\Actions\TeamSummary\ResolveWeeklyTargets;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Models\MonthlyHourTarget;
use App\Models\Organization;
use App\Models\User;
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

test('the workspace work hours set the target, rounded up to the half hour', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $organization->update(['expected_weekly_hours' => 42]);
    $pia = summaryMember($organization, 'Pia Dev');

    expect(weeklyTarget($organization, $pia))->toBe(5 * 510 * 60);
});

test('a member\'s own work hours set their target', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    $organization->users()->updateExistingPivot($pia->id, ['expected_weekly_hours' => 20]);

    expect(weeklyTarget($organization, $pia))->toBe(5 * 14400);
});

test('personal targets do not change the team target', function (Closure $setTarget): void {
    ['organization' => $organization] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    $setTarget($organization, $pia);

    expect(weeklyTarget($organization, $pia))->toBe(5 * 28800);
})->with([
    'default target'           => fn(Organization $organization, User $pia) => setDefaultTarget($organization, $pia, 540),
    'month target per workday' => fn(Organization $organization, User $pia) => $organization->run(fn() => MonthlyHourTarget::factory()->perWorkday(540)->create(['user_id' => $pia->id, 'month' => '2026-11-01'])),
    'month total target'       => fn(Organization $organization, User $pia) => $organization->run(fn() => MonthlyHourTarget::factory()->monthTotal(120)->create(['user_id' => $pia->id, 'month' => '2026-11-01'])),
]);

test('a full PTO workday is not expected and weekend PTO changes nothing', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');

    expect(weeklyTarget($organization, $pia, ptoSeconds: [$pia->id => ['2026-11-18' => 28800, '2026-11-22' => 28800]]))->toBe(4 * 28800);
});

test('a full day of PTO clears the whole day for someone whose work hours are over 8h a day', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    $organization->users()->updateExistingPivot($pia->id, ['expected_weekly_hours' => 45]);
    setDefaultTarget($organization, $pia, 600);

    expect(weeklyTarget($organization, $pia, ptoSeconds: [$pia->id => ['2026-11-18' => 28800]]))->toBe(4 * 32400);
});

test('a partial PTO takes only its own hours off that day', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');

    expect(weeklyTarget($organization, $pia, ptoSeconds: [$pia->id => ['2026-11-18' => 14400, '2026-11-19' => 28800]]))->toBe(3 * 28800 + 14400);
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

test('nobody to summarise gives no targets and no rows', function (): void {
    ['organization' => $organization] = summaryOrganization();

    $window = DashboardWindowDTO::forDates(DashboardPeriod::Range, '2026-11-16', '2026-11-22', $organization->resolvedTimezone());

    $organization->run(fn() => expect(app(ResolveWeeklyTargets::class)->handle($organization, [], $window, [], []))->toBeEmpty()
        ->and(app(BuildWeeklyTeamSummary::class)->handle($organization, [], $window))->toBeEmpty());
});
