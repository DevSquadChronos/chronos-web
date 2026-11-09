<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

function periodTestUser(): User
{
    return User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'America/Sao_Paulo']);
}

function localMidnightUtc(string $date): string
{
    return CarbonImmutable::parse($date . ' 00:00:00', 'America/Sao_Paulo')->utc()->toDateTimeString();
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00', 'UTC'));
});

test('each period resolves to whole local days', function (array $query, string $period, string $startDate, string $endDate): void {
    $user = periodTestUser();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization, $query))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('period', $period)
            ->where('window', [
                'startDate'   => $startDate,
                'endDate'     => $endDate,
                'isSingleDay' => $startDate === $endDate,
            ]));
})->with([
    'today'     => [['period' => 'today'], 'today', '2026-10-07', '2026-10-07'],
    'default'   => [[], 'today', '2026-10-07', '2026-10-07'],
    'yesterday' => [['period' => 'yesterday'], 'yesterday', '2026-10-06', '2026-10-06'],
    '7d'        => [['period' => '7d'], '7d', '2026-10-01', '2026-10-07'],
    '30d'       => [['period' => '30d'], '30d', '2026-09-08', '2026-10-07'],
    'range'     => [['period' => 'range', 'start' => '2026-09-20', 'end' => '2026-09-25'], 'range', '2026-09-20', '2026-09-25'],
]);

test('the window starts at local midnight of the first day and ends before local midnight after the last day', function (array $query, string $startDate, string $endDate): void {
    $user         = periodTestUser();
    $organization = $user->currentOrganization;
    $project      = editTimeProjectFor($organization, $user);

    $firstMoment = CarbonImmutable::parse(localMidnightUtc($startDate), 'UTC');
    $afterEnd    = CarbonImmutable::parse(localMidnightUtc($endDate), 'UTC')->addDay();

    editTimeEntryFor($organization, $user, $project, $firstMoment->toDateTimeString(), $firstMoment->addSeconds(600)->toDateTimeString());
    editTimeEntryFor($organization, $user, $project, $firstMoment->subMinute()->toDateTimeString(), $firstMoment->subMinute()->addSeconds(30)->toDateTimeString());
    editTimeEntryFor($organization, $user, $project, $afterEnd->toDateTimeString(), $afterEnd->addSeconds(1200)->toDateTimeString());

    expect(userDashboardSlot($user, 'summary', $query)['trackedSeconds'])->toBe(600);
})->with([
    'today'     => [['period' => 'today'], '2026-10-07', '2026-10-07'],
    'yesterday' => [['period' => 'yesterday'], '2026-10-06', '2026-10-06'],
    '7d'        => [['period' => '7d'], '2026-10-01', '2026-10-07'],
    '30d'       => [['period' => '30d'], '2026-09-08', '2026-10-07'],
    'range'     => [['period' => 'range', 'start' => '2026-09-20', 'end' => '2026-09-25'], '2026-09-20', '2026-09-25'],
]);

test('an unknown period falls back to today', function (): void {
    $user = periodTestUser();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization, ['period' => 'foo']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('period', 'today')
            ->where('window.startDate', '2026-10-07')
            ->where('window.endDate', '2026-10-07'));
});

test('a date range needs a start and an end', function (): void {
    $user = periodTestUser();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization, ['period' => 'range']))
        ->assertRedirect()
        ->assertSessionHasErrors(['start', 'end']);
});

test('a date range cannot end before it starts', function (): void {
    $user = periodTestUser();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization, ['period' => 'range', 'start' => '2026-10-05', 'end' => '2026-10-04']))
        ->assertRedirect()
        ->assertSessionHasErrors('end');
});

test('a date range spans at most 45 days including both ends', function (): void {
    $user = periodTestUser();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization, ['period' => 'range', 'start' => '2026-08-24', 'end' => '2026-10-07']))
        ->assertOk()
        ->assertSessionHasNoErrors();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization, ['period' => 'range', 'start' => '2026-08-23', 'end' => '2026-10-07']))
        ->assertRedirect()
        ->assertSessionHasErrors('end');
});

test('a date range cannot end after today in the user timezone', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-08 01:00:00', 'UTC'));

    $user = periodTestUser();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization, ['period' => 'range', 'start' => '2026-10-01', 'end' => '2026-10-07']))
        ->assertOk();

    actingAs($user)
        ->get(userDashboardUrl($user->currentOrganization, ['period' => 'range', 'start' => '2026-10-01', 'end' => '2026-10-08']))
        ->assertRedirect()
        ->assertSessionHasErrors('end');
});
