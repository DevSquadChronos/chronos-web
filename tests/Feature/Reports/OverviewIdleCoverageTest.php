<?php

declare(strict_types = 1);

use App\Actions\Dashboard\MeasureTrackedTime;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Models\Organization;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\User;
use Carbon\CarbonImmutable;

/** @return array{owner: User, organization: Organization, project: Project, person: User, session: TrackingSession} */
function idleCoveragePerson(): array
{
    $setup  = reportsOrganization();
    $person = reportsMember($setup['organization'], 'Ivy Idle');

    return [...$setup, 'person' => $person, 'session' => reportsSession($setup['organization'], $person, $setup['project'])];
}

/** @return array<string, mixed> */
function idleCoverageRow(User $viewer): array
{
    return reportsOverviewPeople(reportsOverview($viewer, ['period' => 'last-week']))['Ivy Idle'];
}

test('samples covered by two overlapping entries count once', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'person' => $person, 'session' => $session] = idleCoveragePerson();

    reportsTrack($organization, $person, $project, '2026-10-20 10:00:00', 3600);
    reportsTrack($organization, $person, $project, '2026-10-20 10:30:00', 3600);
    reportsSamples($organization, $session, '2026-10-20 10:40:00', mouse: 50, count: 10);

    expect(idleCoverageRow($owner)['idleSeconds'])->toBe(300);
});

test('back-to-back entries cover the sample on their shared boundary once', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'person' => $person, 'session' => $session] = idleCoveragePerson();

    reportsTrack($organization, $person, $project, '2026-10-20 10:00:00', 1800);
    reportsTrack($organization, $person, $project, '2026-10-20 10:30:00', 1800);
    reportsSamples($organization, $session, '2026-10-20 10:25:00', mouse: 0, count: 10);

    expect(idleCoverageRow($owner)['idleSeconds'])->toBe(600);
});

test('a running entry covers the samples after its start', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'person' => $person, 'session' => $session] = idleCoveragePerson();

    reportsTrack($organization, $person, $project, '2026-10-25 09:00:00', 3600, ['ended_at' => null]);
    reportsSamples($organization, $session, '2026-10-25 08:55:00', mouse: 0, count: 10);

    expect(idleCoverageRow($owner)['idleSeconds'])->toBe(300);
});

test('samples under a soft-deleted entry are not covered', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'person' => $person, 'session' => $session] = idleCoveragePerson();

    reportsTrack($organization, $person, $project, '2026-10-20 14:00:00', 3600);
    $deleted = userDashboardEntry($organization, $person, CarbonImmutable::parse('2026-10-20 10:00:00'), 3600, ['project_id' => $project->id]);
    $organization->run(fn() => $deleted->delete());

    reportsSamples($organization, $session, '2026-10-20 10:10:00', mouse: 0, count: 5);
    reportsSamples($organization, $session, '2026-10-20 14:10:00', mouse: 0, count: 2);

    expect(idleCoverageRow($owner)['idleSeconds'])->toBe(120);
});

test('samples during a time off entry are covered', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'person' => $person, 'session' => $session] = idleCoveragePerson();

    reportsTrack($organization, $person, $project, '2026-10-21 09:00:00', 28800);
    $organization->run(function () use ($person): void {
        $pto = TimeEntry::factory()->pto()->create(['user_id' => $person->id, 'started_at' => CarbonImmutable::parse('2026-10-20 09:00:00')]);
        $pto->forceFill(['started_at' => CarbonImmutable::parse('2026-10-20 09:00:00'), 'ended_at' => CarbonImmutable::parse('2026-10-20 17:00:00')])->save();
    });

    reportsSamples($organization, $session, '2026-10-20 10:00:00', mouse: 0, count: 5);

    expect(idleCoverageRow($owner)['idleSeconds'])->toBe(300);
});

test('samples outside every entry are not counted', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'person' => $person, 'session' => $session] = idleCoveragePerson();

    reportsTrack($organization, $person, $project, '2026-10-20 10:00:00', 3600);
    reportsSamples($organization, $session, '2026-10-20 10:10:00', mouse: 0, count: 1);
    reportsSamples($organization, $session, '2026-10-20 12:00:00', mouse: 0, count: 5);

    expect(idleCoverageRow($owner)['idleSeconds'])->toBe(60);
});

test('an entry that started before the window covers its samples inside the window', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'person' => $person, 'session' => $session] = idleCoveragePerson();

    reportsTrack($organization, $person, $project, '2026-10-18 23:00:00', 7200);
    reportsTrack($organization, $person, $project, '2026-10-20 09:00:00', 28800);
    reportsSamples($organization, $session, '2026-10-19 00:30:00', mouse: 0, count: 5);

    expect(idleCoverageRow($owner)['idleSeconds'])->toBe(300);
});

test('idle time never exceeds tracked time', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project, 'person' => $person, 'session' => $session] = idleCoveragePerson();

    $otherSession = reportsSession($organization, $person, $project);

    reportsTrack($organization, $person, $project, '2026-10-20 10:00:00', 120);
    reportsSamples($organization, $session, '2026-10-20 10:00:00', mouse: 0, count: 2);
    reportsSamples($organization, $otherSession, '2026-10-20 10:00:00', mouse: 0, count: 2);

    expect(idleCoverageRow($owner))
        ->trackedSeconds->toBe(120)
        ->idleSeconds->toBe(120);
});

test('without running entries, samples covered only by a running entry are not idle', function (): void {
    ['organization' => $organization, 'project' => $project, 'person' => $person, 'session' => $session] = idleCoveragePerson();

    reportsTrack($organization, $person, $project, '2026-10-20 10:00:00', 3600);
    reportsTrack($organization, $person, $project, '2026-10-21 10:00:00', 3600, ['ended_at' => null]);
    reportsSamples($organization, $session, '2026-10-20 10:10:00', mouse: 0, count: 2);
    reportsSamples($organization, $session, '2026-10-21 10:10:00', mouse: 0, count: 3);

    $window   = DashboardWindowDTO::forDates(DashboardPeriod::Range, '2026-10-19', '2026-10-25', 'UTC');
    $measured = $organization->run(fn() => app(MeasureTrackedTime::class)->perPerson([$person->id], $window, includeRunning: false));

    expect($measured[$person->id]['idleSeconds'])->toBe(120);
});

test('under a project filter only that project\'s samples inside that project\'s entries are idle', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo, 'person' => $person, 'session' => $apolloSession] = idleCoveragePerson();

    $zeus        = $organization->run(fn() => Project::factory()->create(['name' => 'Zeus']));
    $zeusSession = reportsSession($organization, $person, $zeus);

    reportsTrack($organization, $person, $apollo, '2026-10-20 10:00:00', 3600);
    reportsTrack($organization, $person, $zeus, '2026-10-20 10:30:00', 3600);
    reportsSamples($organization, $apolloSession, '2026-10-20 10:00:00', mouse: 0, count: 5);
    reportsSamples($organization, $zeusSession, '2026-10-20 10:40:00', mouse: 0, count: 5);
    reportsSamples($organization, $apolloSession, '2026-10-20 11:10:00', mouse: 0, count: 2);

    $filtered   = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week', 'project' => [$apollo->id]]))['Ivy Idle'];
    $unfiltered = idleCoverageRow($owner);

    expect($filtered['idleSeconds'])->toBe(300)
        ->and($unfiltered['idleSeconds'])->toBe(720);
});

test('a sample covered by entries on two projects is idle under either project\'s filter, counted once', function (bool $summarized): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $alpha, 'person' => $person, 'session' => $session] = idleCoveragePerson();

    $beta = $organization->run(fn() => Project::factory()->create(['name' => 'Beta']));

    reportsTrack($organization, $person, $alpha, '2026-10-20 10:00:00', 7200);
    reportsTrack($organization, $person, $beta, '2026-10-20 10:30:00', 900);
    reportsSamples($organization, $session, '2026-10-20 10:00:00', mouse: 0, count: 120);

    if ($summarized) {
        summarizeActivityUntil($organization, '2026-10-29 14:45:00');
    }

    $idleUnder = fn(array $projectIds): int => reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week', 'project' => $projectIds]))['Ivy Idle']['idleSeconds'];

    expect($idleUnder([$alpha->id]))->toBe(7200)
        ->and($idleUnder([$alpha->id, $beta->id]))->toBe(7200)
        ->and(idleCoverageRow($owner)['idleSeconds'])->toBe(7200);
})->with(['live' => false, 'summary' => true]);
