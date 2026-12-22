<?php

declare(strict_types = 1);

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\Project;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

/**
 * @param array<string, mixed> $query
 * @return array{rows: array<int, array<string, mixed>>, totals: array<string, mixed>}
 */
function manualTimeSummary(User $viewer, array $query = []): array
{
    /** @var array{rows: array<int, array<string, mixed>>, totals: array<string, mixed>} $summary */
    $summary = reportsSlot($viewer, 'manualTimeSummary', ['tab' => 'manual-time', ...$query]);

    return $summary;
}

/**
 * @param array{rows: array<int, array<string, mixed>>} $summary
 * @return array<string, mixed>
 */
function manualTimeRow(array $summary, string $name): array
{
    return collect($summary['rows'])->firstWhere('name', $name) ?? throw new RuntimeException("No row for {$name}");
}

test('a person with 5h manual of 40h tracked shows 12.5% and is highlighted', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    manualTimeEntry($organization, $alice, $project, 35 * 3600);
    manualTimeAdded($organization, $alice, $project, 5 * 3600, '2026-10-22 09:00:00');

    $row = manualTimeRow(manualTimeSummary($owner), 'Alice Dev');

    expect($row['manualSeconds'])->toBe(5 * 3600)
        ->and($row['trackedSeconds'])->toBe(40 * 3600)
        ->and($row['share'])->toBe(12.5)
        ->and($row['isHighManual'])->toBeTrue()
        ->and($row['edits'])->toBe(1);
});

test('a share of exactly 10% is not highlighted', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    manualTimeEntry($organization, $alice, $project, 9 * 3600);
    manualTimeAdded($organization, $alice, $project, 3600);

    $row = manualTimeRow(manualTimeSummary($owner), 'Alice Dev');

    expect($row['share'])->toEqual(10.0)
        ->and($row['isHighManual'])->toBeFalse();
});

test('people who only tracked time without adding any by hand are not listed', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $bruno = reportsMember($organization, 'Bruno Dev');

    manualTimeEntry($organization, $alice, $project, 8 * 3600);
    manualTimeAdded($organization, $alice, $project, 3600);
    manualTimeEntry($organization, $bruno, $project, 8 * 3600);

    $summary = manualTimeSummary($owner);

    expect(array_column($summary['rows'], 'name'))->toBe(['Alice Dev'])
        ->and($summary['totals']['trackedSeconds'])->toBe(9 * 3600);
});

test('an entry added by hand and then lengthened counts once at its current length', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $added = manualTimeAdded($organization, $alice, $project, 3600, '2026-10-21 18:00:00');

    $organization->run(fn() => $added->update(['ended_at' => '2026-10-21 20:00:00', 'captured_seconds' => 7200, 'tracked_seconds' => 7200]));
    manualTimeAdjustment($organization, $added, TimeEntryAdjustmentAction::Updated, [
        'before' => manualTimeSnapshot('2026-10-21 18:00:00', '2026-10-21 19:00:00', $project->id),
        'after'  => manualTimeSnapshot('2026-10-21 18:00:00', '2026-10-21 20:00:00', $project->id),
    ]);

    $row = manualTimeRow(manualTimeSummary($owner), 'Alice Dev');

    expect($row['manualSeconds'])->toBe(7200)
        ->and($row['trackedSeconds'])->toBe(7200)
        ->and($row['edits'])->toBe(2);
});

test('lengthening a tracked entry counts the added time and shortening one counts nothing', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice     = reportsMember($organization, 'Alice Dev');
    $extended  = manualTimeEntry($organization, $alice, $project, 5400, '2026-10-21 09:00:00');
    $shortened = manualTimeEntry($organization, $alice, $project, 7200, '2026-10-22 09:00:00');

    manualTimeAdjustment($organization, $extended, TimeEntryAdjustmentAction::Updated, [
        'before' => manualTimeSnapshot('2026-10-21 09:00:00', '2026-10-21 10:00:00', $project->id),
        'after'  => manualTimeSnapshot('2026-10-21 09:00:00', '2026-10-21 10:30:00', $project->id),
    ]);
    manualTimeAdjustment($organization, $shortened, TimeEntryAdjustmentAction::Updated, [
        'before' => manualTimeSnapshot('2026-10-22 09:00:00', '2026-10-22 12:00:00', $project->id),
        'after'  => manualTimeSnapshot('2026-10-22 09:00:00', '2026-10-22 11:00:00', $project->id),
    ]);

    $row = manualTimeRow(manualTimeSummary($owner), 'Alice Dev');

    expect($row['manualSeconds'])->toBe(1800)
        ->and($row['edits'])->toBe(2);
});

test('deleted entries count toward neither manual nor tracked time but their changes count as edits', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice   = reportsMember($organization, 'Alice Dev');
    $removed = manualTimeAdded($organization, $alice, $project, 3600);

    manualTimeEntry($organization, $alice, $project, 4 * 3600);
    manualTimeAdded($organization, $alice, $project, 1800, '2026-10-22 18:00:00');
    $organization->run(fn() => $removed->delete());
    manualTimeAdjustment($organization, $removed, TimeEntryAdjustmentAction::Deleted, [
        'before' => manualTimeSnapshot('2026-10-21 18:00:00', '2026-10-21 19:00:00', $project->id),
        'after'  => [],
    ]);

    $row = manualTimeRow(manualTimeSummary($owner), 'Alice Dev');

    expect($row['manualSeconds'])->toBe(1800)
        ->and($row['trackedSeconds'])->toBe(4 * 3600 + 1800)
        ->and($row['edits'])->toBe(3);
});

test('the re-created tail of a split entry is not manual time', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice  = reportsMember($organization, 'Alice Dev');
    $source = manualTimeEntry($organization, $alice, $project, 3600, '2026-10-21 09:00:00');
    $tail   = manualTimeEntry($organization, $alice, $project, 3600, '2026-10-21 11:00:00');

    manualTimeAdjustment($organization, $tail, TimeEntryAdjustmentAction::Created, [
        'before' => [],
        'after'  => [...manualTimeSnapshot('2026-10-21 11:00:00', '2026-10-21 12:00:00', $project->id), 'split_from' => $source->id],
    ]);
    manualTimeAdded($organization, $alice, $project, 1800, '2026-10-22 18:00:00');

    $row = manualTimeRow(manualTimeSummary($owner), 'Alice Dev');

    expect($row['manualSeconds'])->toBe(1800)
        ->and($row['edits'])->toBe(2);
});

test('the period follows the day of the entry, not the day of the change', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice   = reportsMember($organization, 'Alice Dev');
    $inside  = manualTimeAdded($organization, $alice, $project, 3600, '2026-10-21 18:00:00');
    $outside = manualTimeAdded($organization, $alice, $project, 1800, '2026-10-14 18:00:00');

    $organization->run(function () use ($inside, $outside): void {
        TimeEntryAdjustment::query()->whereBelongsTo($inside)->update(['created_at' => '2026-10-28 10:00:00']);
        TimeEntryAdjustment::query()->whereBelongsTo($outside)->update(['created_at' => '2026-10-21 10:00:00']);
    });

    $row = manualTimeRow(manualTimeSummary($owner), 'Alice Dev');

    expect($row['manualSeconds'])->toBe(3600)
        ->and($row['trackedSeconds'])->toBe(3600)
        ->and($row['edits'])->toBe(1);
});

test('the project filter narrows both manual and tracked time', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $alice  = reportsMember($organization, 'Alice Dev');
    $hermes = $organization->run(fn() => Project::factory()->create(['name' => 'Hermes']));

    manualTimeEntry($organization, $alice, $apollo, 4 * 3600);
    manualTimeAdded($organization, $alice, $apollo, 3600);
    manualTimeEntry($organization, $alice, $hermes, 2 * 3600, '2026-10-22 09:00:00');
    manualTimeAdded($organization, $alice, $hermes, 1800, '2026-10-22 18:00:00');

    $row = manualTimeRow(manualTimeSummary($owner, ['project' => [$hermes->id]]), 'Alice Dev');

    expect($row['manualSeconds'])->toBe(1800)
        ->and($row['trackedSeconds'])->toBe(2 * 3600 + 1800)
        ->and($row['edits'])->toBe(1);
});

test('rows are sorted by share and summed in a totals row', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $bruno = reportsMember($organization, 'Bruno Dev');

    manualTimeEntry($organization, $alice, $project, 9 * 3600);
    manualTimeAdded($organization, $alice, $project, 3600);
    manualTimeEntry($organization, $bruno, $project, 3 * 3600);
    manualTimeAdded($organization, $bruno, $project, 3600);

    $summary = manualTimeSummary($owner);

    expect(array_column($summary['rows'], 'name'))->toBe(['Bruno Dev', 'Alice Dev'])
        ->and($summary['totals'])->toEqual([
            'manualSeconds'  => 7200,
            'trackedSeconds' => 14 * 3600,
            'share'          => 14.3,
            'isHighManual'   => true,
            'edits'          => 2,
        ]);
});

test('people without tracked time in the period are not listed', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    reportsMember($organization, 'Idle Ivan');

    manualTimeAdded($organization, $alice, $project, 3600);

    expect(array_column(manualTimeSummary($owner)['rows'], 'name'))->toBe(['Alice Dev']);
});

test('the summary is deferred on the manual time tab and absent on other tabs', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    manualTimeEntry($organization, reportsMember($organization, 'Alice Dev'), $project, 3600);

    $page = fn(string $tab) => actingAs($owner)->get(reportsUrl($organization, ['tab' => $tab]))->assertOk()->viewData('page');

    expect($page('manual-time')['deferredProps']['manual-time'] ?? [])->toContain('manualTimeSummary')
        ->and($page('overview')['props'])->not->toHaveKey('manualTimeSummary')
        ->and($page('overview')['deferredProps'] ?? [])->not->toHaveKey('manual-time');
});

test('paid time off, approved or sent by the integration, is neither manual nor tracked time', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    manualTimeEntry($organization, $alice, $project, 35 * 3600);
    manualTimeAdded($organization, $alice, $project, 5 * 3600, '2026-10-22 09:00:00');

    foreach (['2026-10-19 09:00:00', '2026-10-20 09:00:00'] as $day) {
        manualTimeAdjustment($organization, reportsPto($organization, $alice, $day), TimeEntryAdjustmentAction::Created, [
            'before' => [],
            'after'  => manualTimeSnapshot($day, CarbonImmutable::parse($day, 'UTC')->addHours(8)->toDateTimeString(), $project->id),
        ]);
    }

    $summary = manualTimeSummary($owner);

    expect(manualTimeRow($summary, 'Alice Dev'))->toMatchArray([
        'manualSeconds'  => 5 * 3600,
        'trackedSeconds' => 40 * 3600,
        'edits'          => 1,
    ])->and($summary['totals']['manualSeconds'])->toBe(5 * 3600);
});

test('a person whose only manual-looking entries are paid time off is not listed', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    manualTimeEntry($organization, $alice, $project, 8 * 3600);
    manualTimeAdjustment($organization, reportsPto($organization, $alice, '2026-10-21 09:00:00'), TimeEntryAdjustmentAction::Created, [
        'before' => [],
        'after'  => manualTimeSnapshot('2026-10-21 09:00:00', '2026-10-21 17:00:00', $project->id),
    ]);

    expect(manualTimeSummary($owner)['rows'])->toBeEmpty();
});

test('an edit that gave a running entry its end counts the whole entry as manual', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $entry = manualTimeEntry($organization, reportsMember($organization, 'Alice Dev'), $project, 3600);
    $after = manualTimeSnapshot('2026-10-21 09:00:00', '2026-10-21 10:00:00', $project->id);
    manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Updated, ['before' => [...$after, 'ended_at' => null], 'after' => $after]);

    expect(manualTimeRow(manualTimeSummary($owner), 'Alice Dev')['manualSeconds'])->toBe(3600);
});
