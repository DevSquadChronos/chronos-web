<?php

declare(strict_types = 1);

use App\Actions\Dashboard\MeasureTrackedTime;
use App\Actions\TimeEntries\CreateTimeEntry;
use App\Actions\TimeEntries\DeleteTimeEntry;
use App\Actions\TimeEntries\OverwriteOverlappingEntries;
use App\Actions\TimeEntries\UpdateTimeEntry;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Enums\TimeEntrySource;
use App\Models\Organization;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;

function manualConsistencyEdit(Organization $organization, TimeEntry $entry, User $actor, string $startedAt, string $endedAt): TimeEntry
{
    return $organization->run(fn() => app(UpdateTimeEntry::class)->handle($entry->refresh(), $actor, [
        'started_at'     => CarbonImmutable::parse($startedAt, 'UTC'),
        'ended_at'       => CarbonImmutable::parse($endedAt, 'UTC'),
        'project_id'     => $entry->project_id,
        'task_id'        => null,
        'new_task_title' => null,
        'reason'         => 'Correcting the tracker',
    ]));
}

function manualConsistencyAdd(Organization $organization, User $member, User $actor, int $projectId, string $startedAt, string $endedAt): TimeEntry
{
    return $organization->run(fn() => app(CreateTimeEntry::class)->handle($member, $actor, [
        'started_at'     => CarbonImmutable::parse($startedAt, 'UTC'),
        'ended_at'       => CarbonImmutable::parse($endedAt, 'UTC'),
        'project_id'     => $projectId,
        'task_id'        => null,
        'new_task_title' => null,
        'reason'         => 'Forgot to start the tracker',
        'source'         => TimeEntrySource::Manual,
    ]));
}

/**
 * @param array<string, mixed> $query
 * @param ?array<int, int> $projectIds
 * @return array{overview: int, manualTab: int, measured: int}
 */
function manualConsistencySeconds(Organization $organization, User $viewer, User $member, array $query = [], ?array $projectIds = null): array
{
    $query  = ['period' => 'last-week', ...$query];
    $person = reportsOverviewPeople(reportsOverview($viewer, $query))[$member->name];
    $row    = collect(reportsSlot($viewer, 'manualTimeSummary', ['tab' => 'manual-time', ...$query])['rows'])->firstWhere('userId', $member->id);
    $window = DashboardWindowDTO::forDates(DashboardPeriod::Range, '2026-10-19', '2026-10-25', $organization->resolvedTimezone());

    $measured = $organization->run(fn() => app(MeasureTrackedTime::class)->perPerson([$member->id], $window, $projectIds));

    return [
        'overview'  => $person['manualSeconds'],
        'manualTab' => $row['manualSeconds'] ?? 0,
        'measured'  => $measured[$member->id]['manualSeconds'],
    ];
}

/** @return array<int, string> */
function manualConsistencyFlags(User $viewer, User $member): array
{
    return reportsOverviewPeople(reportsOverview($viewer, ['period' => 'last-week']))[$member->name]['flags'];
}

test('shortening a tracked entry adds no manual time and no high manual flag', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $member = reportsMember($organization, 'Tracked Dev');
    $entry  = reportsTrack($organization, $member, $project, '2026-10-21 09:00:00', 8 * 3600);

    manualConsistencyEdit($organization, $entry, $owner, '2026-10-21 09:00:00', '2026-10-21 16:50:00');

    expect(manualConsistencySeconds($organization, $owner, $member))->toBe(['overview' => 0, 'manualTab' => 0, 'measured' => 0])
        ->and(manualConsistencyFlags($owner, $member))->not->toContain('high-manual');
});

test('moving a tracked entry without changing its length adds no manual time', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $member = reportsMember($organization, 'Tracked Dev');
    $entry  = reportsTrack($organization, $member, $project, '2026-10-21 09:00:00', 2 * 3600);

    manualConsistencyEdit($organization, $entry, $owner, '2026-10-21 13:00:00', '2026-10-21 15:00:00');

    expect(manualConsistencySeconds($organization, $owner, $member))->toBe(['overview' => 0, 'manualTab' => 0, 'measured' => 0]);
});

test('moving the start of a tracked entry later adds no manual time', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $member = reportsMember($organization, 'Tracked Dev');
    $entry  = reportsTrack($organization, $member, $project, '2026-10-21 09:00:00', 8 * 3600);

    manualConsistencyEdit($organization, $entry, $owner, '2026-10-21 10:00:00', '2026-10-21 17:00:00');

    expect(manualConsistencySeconds($organization, $owner, $member))->toBe(['overview' => 0, 'manualTab' => 0, 'measured' => 0]);
});

test('adding time by hand inside a tracked entry counts only the added hour', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $member = reportsMember($organization, 'Tracked Dev');
    reportsTrack($organization, $member, $project, '2026-10-21 09:00:00', 8 * 3600);

    $organization->run(fn() => app(OverwriteOverlappingEntries::class)->handle(
        $member,
        $owner,
        CarbonImmutable::parse('2026-10-21 12:00:00', 'UTC'),
        CarbonImmutable::parse('2026-10-21 13:00:00', 'UTC'),
        'Client call',
    ));
    manualConsistencyAdd($organization, $member, $owner, $project->id, '2026-10-21 12:00:00', '2026-10-21 13:00:00');

    expect(manualConsistencySeconds($organization, $owner, $member))->toBe(['overview' => 3600, 'manualTab' => 3600, 'measured' => 3600]);
});

test('extending a tracked entry counts only the added time everywhere', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $member = reportsMember($organization, 'Tracked Dev');
    $entry  = reportsTrack($organization, $member, $project, '2026-10-21 09:00:00', 8 * 3600);

    manualConsistencyEdit($organization, $entry, $owner, '2026-10-21 09:00:00', '2026-10-21 17:30:00');

    expect(manualConsistencySeconds($organization, $owner, $member))->toBe(['overview' => 1800, 'manualTab' => 1800, 'measured' => 1800]);
});

test('manual time of an entry never exceeds its current length', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $member = reportsMember($organization, 'Tracked Dev');
    $entry  = reportsTrack($organization, $member, $project, '2026-10-21 09:00:00', 3600);

    manualConsistencyEdit($organization, $entry, $owner, '2026-10-21 09:00:00', '2026-10-21 10:30:00');
    manualConsistencyEdit($organization, $entry, $owner, '2026-10-21 09:00:00', '2026-10-21 09:10:00');

    expect(manualConsistencySeconds($organization, $owner, $member))->toBe(['overview' => 600, 'manualTab' => 600, 'measured' => 600]);
});

test('high manual agrees between the overview and the manual time tab', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $over  = reportsMember($organization, 'Over Dev');
    $exact = reportsMember($organization, 'Exact Dev');

    manualConsistencyEdit($organization, reportsTrack($organization, $over, $project, '2026-10-21 08:00:00', 9 * 3600), $owner, '2026-10-21 08:00:00', '2026-10-21 18:01:00');
    manualConsistencyEdit($organization, reportsTrack($organization, $exact, $project, '2026-10-21 08:00:00', 9 * 3600), $owner, '2026-10-21 08:00:00', '2026-10-21 18:00:00');

    $rows = collect(reportsSlot($owner, 'manualTimeSummary', ['tab' => 'manual-time', 'period' => 'last-week'])['rows'])->keyBy('name');

    expect(manualConsistencyFlags($owner, $over))->toContain('high-manual')
        ->and($rows['Over Dev']['isHighManual'])->toBeTrue()
        ->and(manualConsistencyFlags($owner, $exact))->not->toContain('high-manual')
        ->and($rows['Exact Dev']['isHighManual'])->toBeFalse();
});

test('every page agrees under a project filter', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $zeus   = $organization->run(fn() => Project::factory()->create(['name' => 'Zeus']));
    $member = reportsMember($organization, 'Tracked Dev');
    $entry  = reportsTrack($organization, $member, $apollo, '2026-10-21 09:00:00', 4 * 3600);
    reportsTrack($organization, $member, $zeus, '2026-10-22 09:00:00', 4 * 3600);

    manualConsistencyEdit($organization, $entry, $owner, '2026-10-21 09:00:00', '2026-10-21 13:30:00');

    expect(manualConsistencySeconds($organization, $owner, $member, ['project' => [$apollo->id]], [$apollo->id]))->toBe(['overview' => 1800, 'manualTab' => 1800, 'measured' => 1800])
        ->and(manualConsistencySeconds($organization, $owner, $member, ['project' => [$zeus->id]], [$zeus->id]))->toBe(['overview' => 0, 'manualTab' => 0, 'measured' => 0]);
});

test('an entry added by hand counts in full everywhere', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $member = reportsMember($organization, 'Tracked Dev');
    manualConsistencyAdd($organization, $member, $owner, $project->id, '2026-10-21 09:00:00', '2026-10-21 11:00:00');

    expect(manualConsistencySeconds($organization, $owner, $member))->toBe(['overview' => 7200, 'manualTab' => 7200, 'measured' => 7200]);
});

test('an entry added by hand and shortened later counts its current length', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $member = reportsMember($organization, 'Tracked Dev');
    $entry  = manualConsistencyAdd($organization, $member, $owner, $project->id, '2026-10-21 09:00:00', '2026-10-21 11:00:00');

    manualConsistencyEdit($organization, $entry, $owner, '2026-10-21 09:00:00', '2026-10-21 10:30:00');

    expect(manualConsistencySeconds($organization, $owner, $member))->toBe(['overview' => 5400, 'manualTab' => 5400, 'measured' => 5400]);
});

test('every part of an entry added by hand keeps counting in full after time is added over it', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $member = reportsMember($organization, 'Tracked Dev');
    manualConsistencyAdd($organization, $member, $owner, $project->id, '2026-10-21 09:00:00', '2026-10-21 12:00:00');

    foreach ([['2026-10-21 10:00:00', '2026-10-21 10:30:00'], ['2026-10-21 11:00:00', '2026-10-21 11:15:00']] as [$startedAt, $endedAt]) {
        $organization->run(fn() => app(OverwriteOverlappingEntries::class)->handle(
            $member,
            $owner,
            CarbonImmutable::parse($startedAt, 'UTC'),
            CarbonImmutable::parse($endedAt, 'UTC'),
            'Client call',
        ));
        manualConsistencyAdd($organization, $member, $owner, $project->id, $startedAt, $endedAt);
    }

    expect(manualConsistencySeconds($organization, $owner, $member))->toBe(['overview' => 10800, 'manualTab' => 10800, 'measured' => 10800]);
});

test('a deleted entry added by hand adds no manual time', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $member = reportsMember($organization, 'Tracked Dev');
    $entry  = manualConsistencyAdd($organization, $member, $owner, $project->id, '2026-10-21 09:00:00', '2026-10-21 11:00:00');

    $organization->run(fn() => app(DeleteTimeEntry::class)->handle($entry, $owner, 'Added twice'));

    expect(manualConsistencySeconds($organization, $owner, $member))->toBe(['overview' => 0, 'manualTab' => 0, 'measured' => 0]);
});

test('paid time off is never manual time', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $member = reportsMember($organization, 'Tracked Dev');
    reportsPto($organization, $member, '2026-10-21 09:00:00');

    expect(manualConsistencySeconds($organization, $owner, $member))->toBe(['overview' => 0, 'manualTab' => 0, 'measured' => 0]);
});

test('a page that shows manual time scans the edit history once', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $member = reportsMember($organization, 'Tracked Dev');
    manualConsistencyAdd($organization, $member, $owner, $project->id, '2026-10-21 09:00:00', '2026-10-21 11:00:00');

    $overview = capturedQueries(fn() => reportsOverview($owner, ['period' => 'last-week']));
    $kpis     = capturedQueries(fn() => companyDashboardSlot($owner, 'kpis'));

    expect(queriesTouching($overview, 'time_entry_adjustments'))->toBe(1)
        ->and(queriesTouching($kpis, 'time_entry_adjustments'))->toBe(1);
});
