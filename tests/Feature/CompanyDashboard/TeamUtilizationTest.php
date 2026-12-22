<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    // Week of 2–6 Nov 2026; "this week" on Saturday = 5 ended weekdays, 40h default -> 40h expected per person.
    Carbon::setTestNow(Carbon::parse('2026-11-07 20:00:00', 'UTC'));
});

function utilizationFor(User $owner, array $query = ['period' => 'week']): array
{
    return collect(companyDashboardSlot($owner, 'utilization', $query)['teams'])->keyBy('slug')->all();
}

test('utilization compares tracked hours with expected hours and flags capacity', function (float $trackedHours, ?string $flag): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    userDashboardEntry($organization, $member, CarbonImmutable::parse('2026-11-02 00:00', 'UTC'), (int) round($trackedHours * 3600));

    $team = utilizationFor($owner)[DefaultOrganizationRoles::MEMBER];

    expect($team['expectedSeconds'])->toBe(40 * 3600)
        ->and($team['flag'])->toBe($flag);
})->with([
    '69% under'   => [27.6, 'under'],
    '70% no flag' => [28.0, null],
    '90% no flag' => [36.0, null],
    '91% over'    => [36.4, 'over'],
]);

test('a member override and the workspace default both set expected hours', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->update(['expected_weekly_hours' => 30]);
    $partTime = activeMemberOf($organization);
    activeMemberOf($organization);
    $organization->users()->updateExistingPivot($partTime->id, ['expected_weekly_hours' => 20]);

    userDashboardEntry($organization, $partTime, CarbonImmutable::parse('2026-11-02 09:00', 'UTC'), 25 * 3600);

    $team = utilizationFor($owner)[DefaultOrganizationRoles::MEMBER];

    expect($team['expectedSeconds'])->toBe(50 * 3600)
        ->and($team['percent'])->toBe(50);
});

test('a team expected to work zero hours has no percentage', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $organization->users()->updateExistingPivot($member->id, ['expected_weekly_hours' => 0]);

    $team = utilizationFor($owner)[DefaultOrganizationRoles::MEMBER];

    expect($team['percent'])->toBeNull()
        ->and($team['flag'])->toBeNull();
});

test('the team filter shows one row and deactivated members are left out', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    activeMemberOf($organization);
    $former = activeMemberOf($organization);
    $organization->users()->updateExistingPivot($former->id, ['deactivated_at' => now()]);
    activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    $teams = utilizationFor($owner, ['period' => 'week', 'role' => DefaultOrganizationRoles::MEMBER]);

    expect($teams)->toHaveCount(1)
        ->and($teams[DefaultOrganizationRoles::MEMBER]['expectedSeconds'])->toBe(40 * 3600);
});

test('today is left out of utilization while it is in progress', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-06 20:00:00', 'UTC'));

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    userDashboardEntry($organization, $member, CarbonImmutable::parse('2026-11-02 09:00', 'UTC'), 16 * 3600);
    userDashboardEntry($organization, $member, CarbonImmutable::parse('2026-11-06 09:00', 'UTC'), 8 * 3600);

    $team = utilizationFor($owner)[DefaultOrganizationRoles::MEMBER];

    expect($team['expectedSeconds'])->toBe(32 * 3600)
        ->and($team['trackedSeconds'])->toBe(16 * 3600)
        ->and($team['percent'])->toBe(50);
});

test('a week that starts today has no utilization yet', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-02 15:00:00', 'UTC'));
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    userDashboardEntry($organization, activeMemberOf($organization), CarbonImmutable::parse('2026-11-02 09:00', 'UTC'), 3600);

    expect(utilizationFor($owner)[DefaultOrganizationRoles::MEMBER])
        ->toMatchArray(['trackedSeconds' => 0, 'expectedSeconds' => 0, 'percent' => null, 'flag' => null]);
});
