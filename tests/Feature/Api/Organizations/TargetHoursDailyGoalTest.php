<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

function targetGoalUrl(Organization $organization): string
{
    return "/api/organizations/{$organization->slug}/target-hours/daily-goal";
}

test('desktop receives the standard or saved default', function (): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $response = $this->withHeaders(tokenHeaderFor($user))->getJson(targetGoalUrl($organization))
        ->assertOk()
        ->assertJsonPath('dailyGoal.goalSecondsNumerator', 28800)
        ->assertJsonPath('dailyGoal.goalSecondsDenominator', 1)
        ->assertJsonPath('dailyGoal.displayMinutes', 480);

    expect($response->headers->get('Cache-Control'))->toContain('no-store');

    actingAs($user)->put(route('targetHours.default.update', ['organization' => $organization->slug]), ['default_target_minutes' => 450])->assertSessionHasNoErrors();

    $this->withHeaders(tokenHeaderFor($user))->getJson(targetGoalUrl($organization))
        ->assertJsonPath('dailyGoal.goalSecondsNumerator', 27000)
        ->assertJsonPath('dailyGoal.displayMinutes', 450);
});

test('desktop goal follows the work hours rounded up to the half hour until the member saves a target', function (): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $organization->update(['expected_weekly_hours' => 42]);

    $this->withHeaders(tokenHeaderFor($user))->getJson(targetGoalUrl($organization))
        ->assertOk()
        ->assertJsonPath('dailyGoal.goalSecondsNumerator', 30600)
        ->assertJsonPath('dailyGoal.displayMinutes', 510);

    actingAs($user)->put(route('targetHours.default.update', ['organization' => $organization->slug]), ['default_target_minutes' => 450])->assertSessionHasNoErrors();
    $organization->update(['expected_weekly_hours' => 45]);

    $this->withHeaders(tokenHeaderFor($user))->getJson(targetGoalUrl($organization))
        ->assertJsonPath('dailyGoal.displayMinutes', 450);
});

test('desktop receives the exact month-total quotient and rounded label on a weekend', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 12:00:00 UTC'));
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    actingAs($user)->post(route('targetHours.months.store', ['organization' => $organization->slug]), ['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 120])->assertSessionHasNoErrors();

    $this->withHeaders(tokenHeaderFor($user))->getJson(targetGoalUrl($organization))
        ->assertExactJson(['dailyGoal' => [
            'date'                   => '2026-12-12',
            'timezone'               => 'UTC',
            'goalSecondsNumerator'   => 432000,
            'goalSecondsDenominator' => 23,
            'displayMinutes'         => 313,
        ]]);
});

test('one hour month keeps exact progress divisor despite a three-minute label', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 12:00:00 UTC'));
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    actingAs($user)->post(route('targetHours.months.store', ['organization' => $organization->slug]), ['month' => '2026-12', 'mode' => 'month_total', 'month_total_hours' => 1])->assertSessionHasNoErrors();

    $this->withHeaders(tokenHeaderFor($user))->getJson(targetGoalUrl($organization))
        ->assertJsonPath('dailyGoal.goalSecondsNumerator', 3600)
        ->assertJsonPath('dailyGoal.goalSecondsDenominator', 23)
        ->assertJsonPath('dailyGoal.displayMinutes', 3);
});

test('desktop selects the account-local month and uses UTC as fallback', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 12:30:00 UTC'));
    $user         = User::factory()->withOrganization()->create(['timezone' => 'Pacific/Kiritimati']);
    $organization = $user->currentOrganization;
    actingAs($user)->post(route('targetHours.months.store', ['organization' => $organization->slug]), ['month' => '2026-12', 'mode' => 'per_workday', 'per_workday_minutes' => 360])->assertSessionHasNoErrors();

    $this->withHeaders(tokenHeaderFor($user))->getJson(targetGoalUrl($organization))
        ->assertJsonPath('dailyGoal.date', '2026-12-01')
        ->assertJsonPath('dailyGoal.timezone', 'Pacific/Kiritimati')
        ->assertJsonPath('dailyGoal.goalSecondsNumerator', 21600);

    $user->update(['timezone' => null]);
    $this->withHeaders(tokenHeaderFor($user))->getJson(targetGoalUrl($organization))
        ->assertJsonPath('dailyGoal.date', '2026-11-30')
        ->assertJsonPath('dailyGoal.timezone', 'UTC')
        ->assertJsonPath('dailyGoal.goalSecondsNumerator', 28800);
});

test('desktop goal refreshes after a month is reset', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 12:00:00 UTC'));
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;
    $args         = ['organization' => $organization->slug];
    actingAs($user)->post(route('targetHours.months.store', $args), ['month' => '2026-12', 'mode' => 'per_workday', 'per_workday_minutes' => 360])->assertSessionHasNoErrors();

    $this->withHeaders(tokenHeaderFor($user))->getJson(targetGoalUrl($organization))->assertJsonPath('dailyGoal.goalSecondsNumerator', 21600);
    actingAs($user)->delete(route('targetHours.months.destroy', $args + ['month' => '2026-12']))->assertSessionHasNoErrors();
    $this->withHeaders(tokenHeaderFor($user))->getJson(targetGoalUrl($organization))->assertJsonPath('dailyGoal.goalSecondsNumerator', 28800);
});
