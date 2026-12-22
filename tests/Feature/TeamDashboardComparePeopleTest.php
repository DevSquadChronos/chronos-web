<?php

declare(strict_types = 1);

use App\Actions\Dashboard\ResolveTeamDashboardQuery;
use App\Actions\Dashboard\TeamDashboardWidgets;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Enums\MeetingApp;
use App\Enums\TimeEntryAdjustmentAction;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\TrackingSession;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Factories\Sequence;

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

/** @return array<int, string> */
function comparePastWorkdays(): array
{
    return collect(CarbonPeriod::create('2026-09-09', '2026-10-07')->toArray())
        ->reject(fn(CarbonInterface $day) => $day->isWeekend())
        ->map(fn(CarbonInterface $day) => $day->toDateString())
        ->values()
        ->all();
}

/**
 * @param array<string, mixed> $attributes
 *
 * @return array<string, mixed>
 */
function compareTime(User $person, Task $task, string $localStart, int $seconds, array $attributes = []): array
{
    return TimeEntry::factory()->raw([
        'organization_id'      => $task->organization_id,
        'user_id'              => $person->id,
        'project_id'           => $task->project_id,
        'started_at'           => compareLocal($localStart),
        'ended_at'             => compareLocal($localStart)->addSeconds($seconds),
        'captured_seconds'     => $seconds,
        'tracked_seconds'      => $seconds,
        'manually_adjusted_at' => null,
        'created_at'           => now(),
        'updated_at'           => now(),
        ...$attributes,
    ]);
}

/** @return array<int, array<string, mixed>> */
function compareSamples(ActivityFactory $activities, string $localStart, int $count): array
{
    return $activities->count($count)
        ->sequence(fn(Sequence $sequence) => ['captured_at' => compareLocal($localStart)->addMinutes($sequence->index)])
        ->raw(['organization_id' => tenant()?->getTenantKey(), 'created_at' => now(), 'updated_at' => now()]);
}

/**
 * @param array<int, string> $workdays
 *
 * @return array{isWorkingNow: bool, trackedSeconds: int, manualSeconds: int, idleSeconds: int, meetingSeconds: int, daysAbsent: int}
 */
function compareSteadyPerson(User $person, Task $task, array $workdays): array
{
    TimeEntry::query()->insert(array_map(
        fn(string $day) => compareTime($person, $task, "{$day} 09:00", 3600),
        [...$workdays, '2026-09-12', '2026-10-08', '2026-09-08'],
    ));

    return ['isWorkingNow' => false, 'trackedSeconds' => (count($workdays) + 2) * 3600, 'manualSeconds' => 0, 'idleSeconds' => 0, 'meetingSeconds' => 0, 'daysAbsent' => 0];
}

/**
 * @param array<int, string> $workdays
 *
 * @return array{isWorkingNow: bool, trackedSeconds: int, manualSeconds: int, idleSeconds: int, meetingSeconds: int, daysAbsent: int}
 */
function compareManualPerson(User $person, Task $task, array $workdays): array
{
    $entries = [];

    foreach ($workdays as $position => $day) {
        $entries[] = compareTime($person, $task, "{$day} 09:00", 1800, $position % 2 === 0 ? ['manually_adjusted_at' => now()] : []);
    }

    TimeEntry::query()->insert($entries);

    TimeEntryAdjustment::query()->insert(TimeEntry::query()
        ->where('user_id', $person->id)
        ->whereNotNull('manually_adjusted_at')
        ->pluck('id')
        ->map(fn(int $entryId) => [
            'organization_id' => $task->organization_id,
            'time_entry_id'   => $entryId,
            'user_id'         => $person->id,
            'action'          => TimeEntryAdjustmentAction::Created->value,
            'reason'          => 'Forgot to start the tracker',
            'created_at'      => now(),
            'updated_at'      => now(),
        ])
        ->all());

    return ['isWorkingNow' => false, 'trackedSeconds' => count($workdays) * 1800, 'manualSeconds' => (int) ceil(count($workdays) / 2) * 1800, 'idleSeconds' => 0, 'meetingSeconds' => 0, 'daysAbsent' => 0];
}

/**
 * @param array<int, string> $workdays
 *
 * @return array{isWorkingNow: bool, trackedSeconds: int, manualSeconds: int, idleSeconds: int, meetingSeconds: int, daysAbsent: int}
 */
function compareIdlePerson(User $person, Task $task, array $workdays, int $idleSamples): array
{
    $workedDays = array_values(array_filter($workdays, fn(int $position) => $position % 2 === 0, ARRAY_FILTER_USE_KEY));

    TimeEntry::query()->insert(array_map(fn(string $day) => compareTime($person, $task, "{$day} 09:00", 300), $workedDays));

    $session = TrackingSession::factory()->startedBy($person)->syncedAt(now()->subMinute())->create(['task_id' => $task->id, 'organization_id' => $task->organization_id]);

    $idleCapturedAt = array_map(
        fn(int $sample) => compareLocal(sprintf('%s 09:0%d', $workedDays[intdiv($sample, 5)], $sample % 5)),
        range(0, $idleSamples - 1),
    );

    Activity::query()->insert([
        ...Activity::factory()->forSession($session)->idle()
            ->count($idleSamples)
            ->sequence(fn(Sequence $sequence) => ['captured_at' => $idleCapturedAt[$sequence->index]])
            ->raw(['organization_id' => tenant()?->getTenantKey(), 'created_at' => now(), 'updated_at' => now()]),
        ...compareSamples(Activity::factory()->forSession($session)->idle(), '2026-09-05 09:00', 5),
        ...compareSamples(Activity::factory()->forSession($session)->idle(), '2026-10-07 14:00', 5),
    ]);

    return ['isWorkingNow' => true, 'trackedSeconds' => count($workedDays) * 300, 'manualSeconds' => 0, 'idleSeconds' => $idleSamples * 60, 'meetingSeconds' => 0, 'daysAbsent' => count($workdays) - count($workedDays)];
}

/**
 * @param array<int, string> $workdays
 *
 * @return array{isWorkingNow: bool, trackedSeconds: int, manualSeconds: int, idleSeconds: int, meetingSeconds: int, daysAbsent: int}
 */
function compareAbsentPerson(User $person, Task $task, array $workdays): array
{
    TimeEntry::query()->insert([
        compareTime($person, $task, '2026-09-08 09:00', 3600),
        compareTime($person, $task, '2026-10-07 09:00', 600, ['tracked_seconds' => 0]),
    ]);

    $session = TrackingSession::factory()->startedBy($person)->paused()->create(['task_id' => $task->id, 'organization_id' => $task->organization_id]);

    Activity::query()->insert(compareSamples(Activity::factory()->forSession($session)->idle(), '2026-10-07 09:00', 3));

    return ['isWorkingNow' => false, 'trackedSeconds' => 0, 'manualSeconds' => 0, 'idleSeconds' => 0, 'meetingSeconds' => 0, 'daysAbsent' => count($workdays)];
}

/**
 * @param array<int, string> $workdays
 *
 * @return array{isWorkingNow: bool, trackedSeconds: int, manualSeconds: int, idleSeconds: int, meetingSeconds: int, daysAbsent: int}
 */
function compareDensePerson(User $person, Task $task, array $workdays): array
{
    $entries = [];

    foreach ($workdays as $day) {
        $entries[] = compareTime($person, $task, "{$day} 09:00", 1800);
        $entries[] = compareTime($person, $task, "{$day} 14:00", 1800);
    }

    TimeEntry::query()->insert($entries);

    $session = TrackingSession::factory()->startedBy($person)->syncedAt(now()->subMinutes(30))->create(['task_id' => $task->id, 'organization_id' => $task->organization_id]);

    Activity::factory()->forSession($session)->active()->at(now()->subMinute())->create(['organization_id' => $task->organization_id]);

    return ['isWorkingNow' => true, 'trackedSeconds' => count($workdays) * 3600, 'manualSeconds' => 0, 'idleSeconds' => 0, 'meetingSeconds' => 0, 'daysAbsent' => 0];
}

/** @return array<string, mixed> */
function compareVolumePerson(Organization $organization, Task $task, int $index): array
{
    $person   = compareMember($organization, sprintf('Person %02d', $index));
    $workdays = comparePastWorkdays();

    $stats = $organization->run(fn() => match ($index % 5) {
        0 => compareSteadyPerson($person, $task, $workdays),
        1 => compareManualPerson($person, $task, $workdays),
        2 => compareIdlePerson($person, $task, $workdays, 20 + intdiv($index, 5)),
        3 => compareAbsentPerson($person, $task, $workdays),
        4 => compareDensePerson($person, $task, $workdays),
    });

    return ['userId' => $person->id, 'name' => $person->name, 'avatar' => null, 'isDeactivated' => false, ...$stats];
}

/** @return array{queries: array<int, string>, summary: array<string, int>, rows: array<int, array<string, mixed>>, alerts: array<int, array<string, mixed>>} */
function comparePeopleSections(Organization $organization, User $viewer): array
{
    return $organization->run(function () use ($organization, $viewer) {
        $query = app(ResolveTeamDashboardQuery::class)->handle(
            $organization,
            $viewer,
            DashboardWindowDTO::forDates(DashboardPeriod::Past30Days, '2026-09-09', '2026-10-08', 'America/Sao_Paulo'),
            [],
            [],
            [],
        );

        $widgets  = app(TeamDashboardWidgets::class);
        $sections = [];

        $queries = capturedQueries(function () use ($widgets, $query, &$sections): void {
            $sections = [
                'summary' => $widgets->summary($query),
                'rows'    => $widgets->comparePeople($query)['rows'],
                'alerts'  => $widgets->unusualActivity($query)['alerts'],
            ];
        });

        return [...$sections, 'queries' => $queries];
    });
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-08 15:00:00', 'UTC'));
});

test('every selected person gets a row with their tracked, manual and capped idle time', function (): void {
    $lead         = compareLead();
    $organization = $lead->currentOrganization;
    $busy         = compareMember($organization, 'Bruno Busy');
    compareMember($organization, 'Carla Quiet');
    $gone = compareMember($organization, 'Dora Gone');
    $organization->users()->updateExistingPivot($gone->id, ['deactivated_at' => now()]);

    $lead->update(['avatar' => 'https://example.com/olivia.png']);

    userDashboardEntry($organization, $lead, compareLocal('2026-10-08 08:00'), 3600);
    userDashboardEntry($organization, $busy, compareLocal('2026-10-08 08:00'), 120);
    addedByHand($organization, userDashboardEntry($organization, $busy, compareLocal('2026-10-08 09:00'), 600, ['manually_adjusted_at' => now()]));

    $organization->run(function () use ($busy): void {
        $session = TrackingSession::factory()->startedBy($busy)->paused()->create();

        insertActivities($session, [
            ...array_map(fn(int $second) => compareLocal('2026-10-08 08:00')->addSeconds($second), [0, 30, 60, 90]),
            ...activityMinutes(compareLocal('2026-10-08 09:00'), 10),
        ]);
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
            'meetingSeconds' => 0,
            'daysAbsent'     => 0,
        ])
        ->and($rows['Bruno Busy'])->toMatchArray(['trackedSeconds' => 720, 'manualSeconds' => 600, 'idleSeconds' => 720])
        ->and($rows['Carla Quiet'])->toMatchArray(['trackedSeconds' => 0, 'manualSeconds' => 0, 'idleSeconds' => 0]);

    $withGone = compareRows($lead, ['people' => [$lead->id, $gone->id]]);

    expect(array_keys($withGone))->toBe(['Dora Gone', 'Olivia Lead'])
        ->and($withGone['Dora Gone']['isDeactivated'])->toBeTrue();
});

test('the rows add up to the summary', function (): void {
    $lead         = compareLead();
    $organization = $lead->currentOrganization;
    $member       = compareMember($organization, 'Bruno Busy');

    userDashboardEntry($organization, $lead, compareLocal('2026-10-08 08:00'), 3600);
    userDashboardEntry($organization, $member, compareLocal('2026-10-07 08:00'), 1800);
    addedByHand($organization, userDashboardEntry($organization, $member, compareLocal('2026-10-07 09:00'), 600, ['manually_adjusted_at' => now()]));

    $organization->run(function () use ($member): void {
        $session = TrackingSession::factory()->startedBy($member)->paused()->create();

        insertActivities($session, activityMinutes(compareLocal('2026-10-07 08:00'), 5, firstMinute: 1));
    });

    leadEveryProject($lead);

    $rows    = teamDashboardSlot($lead, 'comparePeople', ['period' => '7d'])['rows'];
    $summary = teamDashboardSlot($lead, 'summary', ['period' => '7d']);

    expect(array_sum(array_column($rows, 'trackedSeconds')))->toBe($summary['trackedSeconds'])
        ->and($summary['trackedSeconds'])->toBe(6000)
        ->and(array_sum(array_column($rows, 'manualSeconds')))->toBe($summary['manualSeconds'])
        ->and($summary['manualSeconds'])->toBe(600)
        ->and(array_sum(array_column($rows, 'idleSeconds')))->toBe($summary['idleSeconds'])
        ->and($summary['idleSeconds'])->toBe(300);
});

test('a row shows whether the person is working now', function (): void {
    $lead         = compareLead();
    $organization = $lead->currentOrganization;
    $working      = compareMember($organization, 'Wanda Working');
    $resting      = compareMember($organization, 'Ricardo Resting');

    $organization->run(function () use ($working, $resting): void {
        TrackingSession::factory()->startedBy($working)->syncedAt(now()->subMinute())->create();
        TrackingSession::factory()->startedBy($resting)->syncedAt(now()->subMinutes(30))->create();
    });

    leadEveryProject($lead);

    $rows = compareRows($lead);

    expect($rows['Wanda Working']['isWorkingNow'])->toBeTrue()
        ->and($rows['Ricardo Resting']['isWorkingNow'])->toBeFalse();
});

test('days absent count past weekdays with no time, never the weekend or today, from the joined date', function (): void {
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

test('an entry with no tracked seconds does not count as a worked day', function (): void {
    $lead         = compareLead();
    $organization = $lead->currentOrganization;

    userDashboardEntry($organization, $lead, compareLocal('2026-10-07 09:00'), 3600, ['tracked_seconds' => 0]);

    leadEveryProject($lead);

    expect(compareRows($lead, ['period' => 'yesterday'])['Olivia Lead']['daysAbsent'])->toBe(1);
});

test('time on any project prevents absence, even outside the manager projects or the project filter', function (): void {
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

test('days absent follow the viewer local days across a daylight saving change', function (): void {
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

test('today, and yesterday on a monday, have no absences', function (): void {
    $lead = compareLead();

    leadEveryProject($lead);

    expect(compareRows($lead)['Olivia Lead']['daysAbsent'])->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2026-10-05 15:00:00', 'UTC'));

    expect(compareRows($lead, ['period' => 'yesterday'])['Olivia Lead']['daysAbsent'])->toBe(0);
});

test('the people sections stay correct and keep the same query count as the team grows', function (): void {
    $lead         = compareLead();
    $organization = $lead->currentOrganization;
    $task         = $organization->run(fn() => Task::factory()->create());

    $gone = compareMember($organization, 'Dora Gone');
    userDashboardEntry($organization, $gone, compareLocal('2026-10-07 09:00'), 3600, ['project_id' => $task->project_id]);
    $organization->users()->updateExistingPivot($gone->id, ['deactivated_at' => now()]);

    $expected = [
        'Olivia Lead' => ['userId' => $lead->id, 'name' => 'Olivia Lead', 'avatar' => null, 'isDeactivated' => false, 'isWorkingNow' => false, 'trackedSeconds' => 0, 'manualSeconds' => 0, 'idleSeconds' => 0, 'meetingSeconds' => 0, 'daysAbsent' => 21],
    ];

    foreach (range(1, 5) as $index) {
        $expected[sprintf('Person %02d', $index)] = compareVolumePerson($organization, $task, $index);
    }

    leadEveryProject($lead);

    $smallTeam = comparePeopleSections($organization, $lead);

    foreach (range(6, 60) as $index) {
        $expected[sprintf('Person %02d', $index)] = compareVolumePerson($organization, $task, $index);
    }

    leadEveryProject($lead);

    $largeTeam = comparePeopleSections($organization, $lead);
    $absent    = array_filter($expected, fn(array $row) => $row['daysAbsent'] > 0);

    expect($smallTeam['rows'])->toHaveCount(6)
        ->and(collect($largeTeam['rows'])->keyBy('name')->all())->toBe($expected)
        ->and($largeTeam['summary'])->toBe([
            'trackedSeconds'  => array_sum(array_column($expected, 'trackedSeconds')),
            'manualSeconds'   => array_sum(array_column($expected, 'manualSeconds')),
            'idleSeconds'     => array_sum(array_column($expected, 'idleSeconds')),
            'meetingSeconds'  => array_sum(array_column($expected, 'meetingSeconds')),
            'peopleCount'     => 61,
            'workingNowCount' => 24,
        ])
        ->and($largeTeam['alerts'])->toBe([
            ['type' => 'idle', 'userId' => $expected['Person 57']['userId'], 'name' => 'Person 57', 'idlePercent' => 56, 'idleSeconds' => 1860],
            ['type' => 'absent', 'days' => array_sum(array_column($absent, 'daysAbsent')), 'names' => array_keys($absent)],
        ])
        ->and($largeTeam['queries'])->toHaveCount(count($smallTeam['queries']), implode(PHP_EOL, $largeTeam['queries']))
        ->and(count($largeTeam['queries']))->toBeLessThanOrEqual(8, implode(PHP_EOL, $largeTeam['queries']));
});

test('each row carries its own meeting time and the rows add up to the summary', function (): void {
    $lead         = compareLead();
    $organization = $lead->currentOrganization;
    $member       = compareMember($organization, 'Bruno Busy');

    userDashboardEntry($organization, $lead, compareLocal('2026-10-07 08:00'), 3600);
    userDashboardEntry($organization, $member, compareLocal('2026-10-07 08:00'), 3600);

    $organization->run(function () use ($lead, $member): void {
        foreach ([[$lead, 4], [$member, 9]] as [$person, $minutes]) {
            $session = TrackingSession::factory()->startedBy($person)->paused()->create();

            insertActivities($session, activityMinutes(compareLocal('2026-10-07 08:00'), $minutes, firstMinute: 1), meetingApp: MeetingApp::Zoom);
        }
    });

    leadEveryProject($lead);

    $rows    = collect(teamDashboardSlot($lead, 'comparePeople', ['period' => '7d'])['rows'])->keyBy('name');
    $summary = teamDashboardSlot($lead, 'summary', ['period' => '7d']);

    expect($rows['Olivia Lead']['meetingSeconds'])->toBe(240)
        ->and($rows['Bruno Busy']['meetingSeconds'])->toBe(540)
        ->and($summary['meetingSeconds'])->toBe(780);
});

test('a compared person carries the uploaded icon instead of the google photo', function (): void {
    $lead         = compareLead();
    $organization = $lead->currentOrganization;
    $busy         = compareMember($organization, 'Bruno Busy');
    giveUploadedIcon($busy);

    leadEveryProject($lead);

    expectUploadedIcon(compareRows($lead)['Bruno Busy']['avatar']);
});
