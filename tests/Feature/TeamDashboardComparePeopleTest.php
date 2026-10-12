<?php

declare(strict_types = 1);

use App\Actions\Dashboard\ResolveTeamDashboardQuery;
use App\Actions\Dashboard\TeamDashboardWidgets;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

function compareLocal(string $localDateTime, string $timezone = 'America/Sao_Paulo'): CarbonImmutable
{
    return CarbonImmutable::parse($localDateTime, $timezone)->utc();
}

function compareMember(Organization $organization, string $name, string $joinedLocal = '2026-09-01 09:00', string $timezone = 'America/Sao_Paulo'): User
{
    $member = User::factory()->create(['name' => $name]);

    $organization->users()->attach($member, [
        'role_id'    => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER),
        'created_at' => compareLocal($joinedLocal, $timezone),
    ]);

    return $member;
}

function compareLead(string $timezone = 'America/Sao_Paulo'): User
{
    $lead = teamLead(['name' => 'Olivia Lead', 'timezone' => $timezone]);

    $lead->currentOrganization->users()->updateExistingPivot($lead->id, ['created_at' => compareLocal('2026-09-01 09:00', $timezone)]);

    return $lead;
}

/**
 * @param array<string, mixed> $query
 *
 * @return array<int, array<string, mixed>>
 */
function compareRows(User $viewer, array $query = []): array
{
    /** @var array<int, array<string, mixed>> $rows */
    $rows = teamDashboardSlot($viewer, 'comparePeople', $query)['rows'];

    return collect($rows)->keyBy('name')->all();
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-08 15:00:00', 'UTC'));
});

test('every selected person gets a row with their tracked, manual and capped idle time', function () {
    $lead         = compareLead();
    $organization = $lead->currentOrganization;
    $busy         = compareMember($organization, 'Bruno Busy');
    compareMember($organization, 'Carla Quiet');
    $gone = compareMember($organization, 'Dora Gone');
    $organization->users()->updateExistingPivot($gone->id, ['deactivated_at' => now()]);

    $lead->update(['avatar' => 'https://example.com/olivia.png']);

    userDashboardEntry($organization, $lead, compareLocal('2026-10-08 08:00'), 3600);
    userDashboardEntry($organization, $busy, compareLocal('2026-10-08 08:00'), 120);
    userDashboardEntry($organization, $busy, compareLocal('2026-10-08 09:00'), 600, ['manually_adjusted_at' => now()]);

    $organization->run(function () use ($busy) {
        $session = TrackingSession::factory()->startedBy($busy)->paused()->create();

        foreach (range(1, 20) as $minute) {
            Activity::factory()->forSession($session)->idle()->at(compareLocal('2026-10-08 08:00')->addMinutes($minute))->create();
        }
    });

    leadEveryProject($lead);

    $rows = compareRows($lead);

    expect(array_keys($rows))->toBe(['Bruno Busy', 'Carla Quiet', 'Olivia Lead'])
        ->and($rows['Olivia Lead'])->toBe([
            'userId'         => $lead->id,
            'name'           => 'Olivia Lead',
            'avatar'         => 'https://example.com/olivia.png',
            'isDeactivated'  => false,
            'isWorkingNow'   => false,
            'trackedSeconds' => 3600,
            'manualSeconds'  => 0,
            'idleSeconds'    => 0,
            'daysAbsent'     => 0,
        ])
        ->and($rows['Bruno Busy'])->toMatchArray(['trackedSeconds' => 720, 'manualSeconds' => 600, 'idleSeconds' => 720])
        ->and($rows['Carla Quiet'])->toMatchArray(['trackedSeconds' => 0, 'manualSeconds' => 0, 'idleSeconds' => 0]);

    $withGone = compareRows($lead, ['people' => [$lead->id, $gone->id]]);

    expect(array_keys($withGone))->toBe(['Dora Gone', 'Olivia Lead'])
        ->and($withGone['Dora Gone']['isDeactivated'])->toBeTrue();
});

test('the rows add up to the summary', function () {
    $lead         = compareLead();
    $organization = $lead->currentOrganization;
    $member       = compareMember($organization, 'Bruno Busy');

    userDashboardEntry($organization, $lead, compareLocal('2026-10-08 08:00'), 3600);
    userDashboardEntry($organization, $member, compareLocal('2026-10-07 08:00'), 1800);

    leadEveryProject($lead);

    $rows    = teamDashboardSlot($lead, 'comparePeople', ['period' => '7d'])['rows'];
    $summary = teamDashboardSlot($lead, 'summary', ['period' => '7d']);

    expect(array_sum(array_column($rows, 'trackedSeconds')))->toBe($summary['trackedSeconds'])
        ->and($summary['trackedSeconds'])->toBe(5400);
});

test('a row shows whether the person is working now', function () {
    $lead         = compareLead();
    $organization = $lead->currentOrganization;
    $working      = compareMember($organization, 'Wanda Working');
    $resting      = compareMember($organization, 'Ricardo Resting');

    $organization->run(function () use ($working, $resting) {
        TrackingSession::factory()->startedBy($working)->syncedAt(now()->subMinute())->create();
        TrackingSession::factory()->startedBy($resting)->syncedAt(now()->subMinutes(30))->create();
    });

    leadEveryProject($lead);

    $rows = compareRows($lead);

    expect($rows['Wanda Working']['isWorkingNow'])->toBeTrue()
        ->and($rows['Ricardo Resting']['isWorkingNow'])->toBeFalse();
});

test('days absent count past weekdays with no time, never the weekend or today, from the joined date', function () {
    $lead         = compareLead();
    $organization = $lead->currentOrganization;
    $patchy       = compareMember($organization, 'Paula Patchy');
    $newcomer     = compareMember($organization, 'Nina Newcomer', '2026-10-06 10:00');
    compareMember($organization, 'Ivo Idle');

    foreach (['2026-10-02', '2026-10-05', '2026-10-06', '2026-10-07'] as $day) {
        userDashboardEntry($organization, $lead, compareLocal("{$day} 09:00"), 3600);
    }

    foreach (['2026-10-02', '2026-10-05', '2026-10-07'] as $day) {
        userDashboardEntry($organization, $patchy, compareLocal("{$day} 09:00"), 3600);
    }

    userDashboardEntry($organization, $patchy, compareLocal('2026-10-03 09:00'), 3600);
    userDashboardEntry($organization, $newcomer, compareLocal('2026-10-08 09:00'), 3600);

    leadEveryProject($lead);

    $rows = compareRows($lead, ['period' => '7d']);

    expect($rows['Olivia Lead']['daysAbsent'])->toBe(0)
        ->and($rows['Paula Patchy']['daysAbsent'])->toBe(1)
        ->and($rows['Nina Newcomer']['daysAbsent'])->toBe(2)
        ->and($rows['Ivo Idle']['daysAbsent'])->toBe(4);
});

test('an entry with no tracked seconds does not count as a worked day', function () {
    $lead         = compareLead();
    $organization = $lead->currentOrganization;

    userDashboardEntry($organization, $lead, compareLocal('2026-10-07 09:00'), 3600, ['tracked_seconds' => 0]);

    leadEveryProject($lead);

    expect(compareRows($lead, ['period' => 'yesterday'])['Olivia Lead']['daysAbsent'])->toBe(1);
});

test('time on any project prevents absence, even outside the manager projects or the project filter', function () {
    $lead         = compareLead();
    $organization = $lead->currentOrganization;
    $manager      = compareMember($organization, 'Manny Manager');
    $member       = compareMember($organization, 'Bruno Busy');
    $organization->users()->updateExistingPivot($manager->id, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);
    $manager->update(['timezone' => 'America/Sao_Paulo', 'current_organization_id' => $organization->id]);

    [$own, $other] = $organization->run(fn() => [Project::factory()->create(), Project::factory()->create()]);

    attachToProject($organization, $own, $manager);
    attachToProject($organization, $own, $member);

    userDashboardEntry($organization, $member, compareLocal('2026-10-07 09:00'), 3600, ['project_id' => $other->id]);

    leadEveryProject($lead);

    expect(compareRows($manager, ['period' => 'yesterday'])['Bruno Busy'])->toMatchArray(['trackedSeconds' => 0, 'daysAbsent' => 0])
        ->and(compareRows($lead, ['period' => 'yesterday', 'project' => [$own->id]])['Bruno Busy'])->toMatchArray(['trackedSeconds' => 0, 'daysAbsent' => 0]);
});

test('days absent follow the viewer local days across a daylight saving change', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-05 15:00:00', 'UTC'));

    $lead         = compareLead('America/New_York');
    $organization = $lead->currentOrganization;

    userDashboardEntry($organization, $lead, compareLocal('2026-10-30 10:00', 'America/New_York'), 3600);
    userDashboardEntry($organization, $lead, compareLocal('2026-11-01 23:30', 'America/New_York'), 1800);
    userDashboardEntry($organization, $lead, compareLocal('2026-11-03 10:00', 'America/New_York'), 3600);
    userDashboardEntry($organization, $lead, compareLocal('2026-11-04 10:00', 'America/New_York'), 3600);

    leadEveryProject($lead);

    expect(compareRows($lead, ['period' => '7d'])['Olivia Lead']['daysAbsent'])->toBe(1);
});

test('today, and yesterday on a monday, have no absences', function () {
    $lead = compareLead();

    leadEveryProject($lead);

    expect(compareRows($lead)['Olivia Lead']['daysAbsent'])->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-10-05 15:00:00', 'UTC'));

    expect(compareRows($lead, ['period' => 'yesterday'])['Olivia Lead']['daysAbsent'])->toBe(0);
});

test('the people sections stay within a fixed query budget', function () {
    $lead         = compareLead();
    $organization = $lead->currentOrganization;

    $people = collect(range(1, 19))->map(fn(int $n) => compareMember($organization, "Person {$n}"));

    $organization->run(function () use ($people) {
        foreach ($people as $index => $person) {
            foreach (range(0, 29, 3) as $daysAgo) {
                TimeEntry::factory()->create([
                    'user_id'          => $person->id,
                    'started_at'       => compareLocal('2026-10-08 09:00')->subDays($daysAgo + $index % 3),
                    'ended_at'         => compareLocal('2026-10-08 10:00')->subDays($daysAgo + $index % 3),
                    'captured_seconds' => 3600,
                    'tracked_seconds'  => 3600,
                ]);
            }

            $session = TrackingSession::factory()->startedBy($person)->create();
            Activity::factory()->forSession($session)->idle()->at(now()->subMinute())->create();
        }
    });

    $queries = $organization->run(function () use ($organization, $lead) {
        $query = app(ResolveTeamDashboardQuery::class)->handle(
            $organization,
            $lead,
            DashboardWindowDTO::forDates(DashboardPeriod::Past30Days, '2026-09-09', '2026-10-08', 'America/Sao_Paulo'),
            [],
            [],
            [],
        );

        $widgets = app(TeamDashboardWidgets::class);

        return capturedQueries(function () use ($widgets, $query) {
            $widgets->summary($query);
            $widgets->comparePeople($query);
            $widgets->unusualActivity($query);
        });
    });

    expect(count($queries))->toBeLessThanOrEqual(10);
});
