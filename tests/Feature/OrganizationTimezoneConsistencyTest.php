<?php

declare(strict_types = 1);

use App\Http\Requests\TimeEntries\ShowDayRequest;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

use Tests\Support\TimezoneConsistency;

/**
 * 02:30 UTC on 2026-10-21 is 22:30 on the 20th in New York, 23:30 on the 20th in São Paulo
 * and 11:30 on the 21st in Tokyo.
 */
const TZ_INSTANT = '2026-10-21 02:30:00';

test('viewers without a personal timezone get identical report and time edit numbers from the organization default', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();
    $organization->update(['timezone' => 'America/New_York']);

    $pia = reportsMember($organization, 'Pia Dev');
    reportsTrack($organization, $pia, $project, TZ_INSTANT, 3600);

    $viewers = TimezoneConsistency::viewersWithoutPersonalZone($owner, $organization);
    $query   = ['period' => 'range', 'start' => '2026-10-19', 'end' => '2026-10-25'];

    $overviews = array_map(fn($viewer) => reportsOverview($viewer, $query), $viewers);
    $rows      = array_map(fn(array $overview) => reportsOverviewPeople($overview)['Pia Dev'], $overviews);

    expect($rows[0]['days'][1]['seconds'])->toBe(3600)
        ->and($rows[0]['days'][2]['seconds'])->toBe(0)
        ->and($rows[1])->toEqual($rows[0])
        ->and($overviews[1]['totals'])->toEqual($overviews[0]['totals']);

    foreach ($viewers as $viewer) {
        actingAs($viewer)
            ->withSession([ShowDayRequest::SESSION_KEY => '2026-10-20'])
            ->get(editTimeUrl($organization, ['member' => $pia->id]))
            ->assertInertia(fn(Assert $page) => $page
                ->where('timezone', 'America/New_York')
                ->where('date', '2026-10-20')
                ->where('summary.trackedSeconds', 3600)
                ->has('entries.data', 1));

        actingAs($viewer)
            ->withSession([ShowDayRequest::SESSION_KEY => '2026-10-21'])
            ->get(editTimeUrl($organization, ['member' => $pia->id]))
            ->assertInertia(fn(Assert $page) => $page
                ->where('summary.trackedSeconds', 0)
                ->has('entries.data', 0));
    }
});

test('a PTO near midnight UTC lands on the same organization default day for every viewer without a personal timezone', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $organization->update(['timezone' => 'America/New_York']);

    $pia = reportsMember($organization, 'Pia Dev');
    reportsPto($organization, $pia, TZ_INSTANT);

    $viewers = TimezoneConsistency::viewersWithoutPersonalZone($owner, $organization);

    foreach ($viewers as $viewer) {
        $row = reportsOverviewPeople(reportsOverview($viewer, ['period' => 'last-week']))['Pia Dev'];

        expect($row['days'][1])->toBe(['seconds' => 0, 'ptoSeconds' => 5400, 'state' => 'pto'])
            ->and($row['days'][2])->toBe(['seconds' => 0, 'ptoSeconds' => 23400, 'state' => 'pto'])
            ->and($row['expectedSeconds'])->toBe(115200);
    }
});

test('a stored personal timezone overrides the organization default', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();
    $organization->update(['timezone' => 'America/New_York']);

    $pia = reportsMember($organization, 'Pia Dev');
    reportsTrack($organization, $pia, $project, TZ_INSTANT, 3600);

    $query = ['period' => 'range', 'start' => '2026-10-19', 'end' => '2026-10-25'];

    $owner->update(['timezone' => null]);
    $defaultDays = reportsOverviewPeople(reportsOverview($owner->refresh(), $query))['Pia Dev']['days'];

    $owner->update(['timezone' => 'Asia/Tokyo']);
    $ownDays = reportsOverviewPeople(reportsOverview($owner->refresh(), $query))['Pia Dev']['days'];

    expect($defaultDays[1]['seconds'])->toBe(3600)
        ->and($ownDays[1]['seconds'])->toBe(0)
        ->and($ownDays[2]['seconds'])->toBe(3600);
});

test('changing the organization timezone neither loses nor duplicates tracked time', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();
    $organization->update(['timezone' => 'America/New_York']);

    $pia = reportsMember($organization, 'Pia Dev');
    reportsTrack($organization, $pia, $project, TZ_INSTANT, 3600);
    reportsTrack($organization, $pia, $project, '2026-10-24 20:00:00', 1800);

    $query    = ['period' => 'range', 'start' => '2026-10-19', 'end' => '2026-10-25'];
    $entries  = fn() => $organization->run(fn() => TimeEntry::query()->orderBy('id')->get(['id', 'started_at', 'ended_at', 'tracked_seconds'])->toArray());
    $tracked  = fn() => reportsOverview($owner, $query)['totals']['trackedSeconds'];
    $dayOfPia = fn() => collect(reportsOverviewPeople(reportsOverview($owner, $query))['Pia Dev']['days'])->pluck('seconds')->all();

    $entriesBefore = $entries();
    $daysBefore    = $dayOfPia();

    expect($tracked())->toBe(5400);

    actingAs($owner)
        ->put(route('organization.timezone.update', ['organization' => $organization->slug]), ['timezone' => 'Asia/Tokyo'])
        ->assertSessionHasNoErrors();

    expect($organization->fresh()->timezone)->toBe('Asia/Tokyo')
        ->and($tracked())->toBe(5400)
        ->and($entries())->toEqual($entriesBefore)
        ->and($dayOfPia())->not->toBe($daysBefore)
        ->and(array_sum($dayOfPia()))->toBe(5400);
});

test('the overview export and the on-screen heatmap hold the same hours per day', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();
    $organization->update(['timezone' => 'America/New_York']);

    $pia = reportsMember($organization, 'Pia Dev');
    reportsTrack($organization, $pia, $project, TZ_INSTANT, 5400);
    reportsTrack($organization, $pia, $project, '2026-10-22 14:00:00', 1800);

    $query    = ['period' => 'last-week'];
    $overview = reportsOverview($owner, $query);
    $csv      = reportsCsv(actingAs($owner)->get(reportsExportUrl($organization, 'hours-by-day', $query)));
    $row      = collect($csv)->firstWhere(0, 'Pia Dev');
    $onScreen = reportsOverviewPeople($overview)['Pia Dev']['days'];

    $expected = array_map(fn(array $day): string => $day['seconds'] === 0 ? '0' : number_format($day['seconds'] / 3600, 1, '.', ''), $onScreen);

    expect($csv[0][1])->toBe('2026-10-19')
        ->and(array_slice($row, 1))->toBe($expected)
        ->and($expected[1])->toBe('1.5');
});

test('the dashboard export and the dashboard timeline hold the same seconds per day', function (): void {
    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => null]);
    $organization = $user->currentOrganization;
    $organization->update(['timezone' => 'America/New_York']);

    $this->travelTo(CarbonImmutable::parse('2026-10-21 15:00:00', 'UTC'));

    userDashboardEntry($organization, $user, CarbonImmutable::parse(TZ_INSTANT, 'UTC'), 3600);
    userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-21 13:00:00', 'UTC'), 1200);

    $onScreen = collect(['yesterday', 'today'])
        ->map(fn(string $period): array => userDashboardSlot($user, 'timeline', ['period' => $period])['days'][0])
        ->pluck('trackedSeconds', 'date');
    $exported = collect(array_slice(reportsCsvRows(actingAs($user)->get(userDashboardExportUrl($organization, ['period' => '7d']))), 1))
        ->groupBy(0)
        ->map(fn($rows) => $rows->sum(fn(array $row): int => TimezoneConsistency::seconds($row[3])));

    expect($exported->all())->toBe(['2026-10-20' => 3600, '2026-10-21' => 1200])
        ->and($onScreen->all())->toBe($exported->all());
});
