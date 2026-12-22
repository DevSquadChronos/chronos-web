<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

function timelineLocal(string $dateTime): CarbonImmutable
{
    return CarbonImmutable::parse($dateTime, 'America/Sao_Paulo');
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00', 'UTC'));
});

test('a day with no entries has no bands and no start or finish', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'America/Sao_Paulo']);

    userDashboardEntry($user->currentOrganization, $user, timelineLocal('2026-10-06 09:00'), 600);

    $days = userDashboardSlot($user, 'timeline')['days'];

    expect($days)->toBe([
        ['date' => '2026-10-07', 'startedAt' => null, 'finishedAt' => null, 'trackedSeconds' => 0, 'bands' => []],
    ]);
});

test('each day carries its tracked seconds', function (): void {
    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, timelineLocal('2026-10-07 08:00'), 3600);
    userDashboardEntry($organization, $user, timelineLocal('2026-10-07 10:00'), 1800, ['tracked_seconds' => 1200]);

    expect(userDashboardSlot($user, 'timeline')['days'][0]['trackedSeconds'])->toBe(3600 + 1200);
});

test('bands are the closed entries of the day ordered by start, labelled with the project', function (): void {
    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $user->currentOrganization;
    $project      = $organization->run(fn() => Project::factory()->create(['name' => 'Chronos']));

    $late    = userDashboardEntry($organization, $user, timelineLocal('2026-10-07 10:00'), 1800, ['project_id' => $project->id, 'manually_adjusted_at' => now()]);
    $early   = userDashboardEntry($organization, $user, timelineLocal('2026-10-07 08:00'), 3600, ['project_id' => $project->id]);
    $running = $organization->run(fn() => TimeEntry::factory()->forUser($user->id)->forProject($project)->open()->create([
        'started_at' => timelineLocal('2026-10-07 11:30')->utc(),
    ]));

    $day = userDashboardSlot($user, 'timeline')['days'][0];

    expect($day['bands'])->toBe([
        [
            'id'          => $early->id,
            'startedAt'   => '2026-10-07T11:00:00.000Z',
            'endedAt'     => '2026-10-07T12:00:00.000Z',
            'manualSpans' => [],
            'isPto'       => false,
            'label'       => 'Chronos',
        ],
        [
            'id'          => $late->id,
            'startedAt'   => '2026-10-07T13:00:00.000Z',
            'endedAt'     => '2026-10-07T13:30:00.000Z',
            'manualSpans' => [],
            'isPto'       => false,
            'label'       => 'Chronos',
        ],
    ])
        ->and(array_column($day['bands'], 'id'))->not->toContain($running->id)
        ->and($day['startedAt'])->toBe('2026-10-07T11:00:00.000Z')
        ->and($day['finishedAt'])->toBe('2026-10-07T13:30:00.000Z');
});

test('an edited entry carries only the stretch added by hand on its band', function (): void {
    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $user->currentOrganization;
    $entry        = userDashboardEntry($organization, $user, timelineLocal('2026-10-07 08:00'), 3600);

    editTimeEdit($organization, $entry, $user, '2026-10-07T11:00:00Z', '2026-10-07T12:20:00Z');

    expect(userDashboardSlot($user, 'timeline')['days'][0]['bands'][0]['manualSpans'])->toBe([
        ['startedAt' => '2026-10-07T12:00:00.000Z', 'endedAt' => '2026-10-07T12:20:00.000Z'],
    ]);
});

test('the day readout uses the latest end, not the end of the last started entry', function (): void {
    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, timelineLocal('2026-10-07 08:00'), 4 * 3600);
    userDashboardEntry($organization, $user, timelineLocal('2026-10-07 09:00'), 600);

    $day = userDashboardSlot($user, 'timeline')['days'][0];

    expect($day['startedAt'])->toBe('2026-10-07T11:00:00.000Z')
        ->and($day['finishedAt'])->toBe('2026-10-07T15:00:00.000Z');
});

test('an entry belongs to the local day it starts on', function (): void {
    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $user->currentOrganization;

    $entry = userDashboardEntry($organization, $user, timelineLocal('2026-10-06 22:30'), 3600);

    $yesterday = userDashboardSlot($user, 'timeline', ['period' => 'yesterday'])['days'][0];
    $today     = userDashboardSlot($user, 'timeline')['days'][0];

    expect($yesterday['date'])->toBe('2026-10-06')
        ->and(array_column($yesterday['bands'], 'id'))->toBe([$entry->id])
        ->and($today['bands'])->toBe([]);
});

test('an entry left with no counted time draws no band and leaves the day bounds alone', function (): void {
    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, timelineLocal('2026-10-07 07:00'), 1800, ['tracked_seconds' => 0]);
    $counted = userDashboardEntry($organization, $user, timelineLocal('2026-10-07 08:00'), 3600);
    userDashboardEntry($organization, $user, timelineLocal('2026-10-07 10:00'), 1800, ['tracked_seconds' => 0]);

    $day = userDashboardSlot($user, 'timeline')['days'][0];

    expect(array_column($day['bands'], 'id'))->toBe([$counted->id])
        ->and($day['startedAt'])->toBe('2026-10-07T11:00:00.000Z')
        ->and($day['finishedAt'])->toBe('2026-10-07T12:00:00.000Z');
});
