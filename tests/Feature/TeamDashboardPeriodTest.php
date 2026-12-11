<?php

declare(strict_types = 1);

use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

function teamPeriodLead(string $timezone = 'America/Sao_Paulo'): User
{
    return teamLead(['timezone' => $timezone]);
}

function teamPeriodMidnight(string $date, string $timezone = 'America/Sao_Paulo'): CarbonImmutable
{
    return CarbonImmutable::parse($date . ' 00:00:00', $timezone)->utc();
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00', 'UTC'));
});

test('each period resolves to whole local days and counts everyone inside them', function (array $query, string $period, string $startDate, string $endDate): void {
    $lead         = teamPeriodLead();
    $organization = $lead->currentOrganization;
    $member       = activeMemberOf($organization);

    $firstMoment = teamPeriodMidnight($startDate);
    $afterEnd    = teamPeriodMidnight($endDate)->addDay();

    userDashboardEntry($organization, $lead, $firstMoment, 600);
    userDashboardEntry($organization, $member, $firstMoment->addMinutes(5), 300);
    userDashboardEntry($organization, $member, $firstMoment->subMinute(), 30);
    userDashboardEntry($organization, $lead, $afterEnd, 1200);

    leadEveryProject($lead);

    actingAs($lead)
        ->get(teamDashboardUrl($organization, $query))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('period', $period)
            ->where('window', [
                'startDate'   => $startDate,
                'endDate'     => $endDate,
                'isSingleDay' => $startDate === $endDate,
            ]));

    expect(teamDashboardSlot($lead, 'summary', $query)['trackedSeconds'])->toBe(900);
})->with([
    'today'     => [['period' => 'today'], 'today', '2026-10-07', '2026-10-07'],
    'yesterday' => [['period' => 'yesterday'], 'yesterday', '2026-10-06', '2026-10-06'],
    '7d'        => [['period' => '7d'], '7d', '2026-10-01', '2026-10-07'],
    '30d'       => [['period' => '30d'], '30d', '2026-09-08', '2026-10-07'],
    'range'     => [['period' => 'range', 'start' => '2026-09-20', 'end' => '2026-09-25'], 'range', '2026-09-20', '2026-09-25'],
]);

test('the viewer timezone sets the day boundaries for everyone', function (): void {
    $lead         = teamPeriodLead();
    $organization = $lead->currentOrganization;
    $member       = activeMemberOf($organization);
    $member->update(['timezone' => 'Asia/Tokyo']);

    userDashboardEntry($organization, $member, CarbonImmutable::parse('2026-10-07 02:00:00', 'UTC'), 600);

    leadEveryProject($lead);

    expect(teamDashboardSlot($lead, 'summary')['trackedSeconds'])->toBe(0)
        ->and(teamDashboardSlot($lead, 'summary', ['period' => 'yesterday'])['trackedSeconds'])->toBe(600);

    $lead->update(['timezone' => 'UTC']);

    expect(teamDashboardSlot($lead, 'summary')['trackedSeconds'])->toBe(600);
});

test('the date range validation applies to the team dashboard too', function (array $query, string $error): void {
    $lead = teamPeriodLead();

    leadEveryProject($lead);

    actingAs($lead)
        ->get(teamDashboardUrl($lead->currentOrganization, $query))
        ->assertRedirect()
        ->assertSessionHasErrors($error);
})->with([
    'end before start' => [['period' => 'range', 'start' => '2026-10-05', 'end' => '2026-10-04'], 'end'],
    'forty-six days'   => [['period' => 'range', 'start' => '2026-08-23', 'end' => '2026-10-07'], 'end'],
    'future end'       => [['period' => 'range', 'start' => '2026-10-01', 'end' => '2026-10-08'], 'end'],
]);
