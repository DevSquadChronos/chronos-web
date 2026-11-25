<?php

declare(strict_types = 1);

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\Project;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

/**
 * @param array<string, mixed> $query
 * @return array{data: array<int, array<string, mixed>>, current_page: int, last_page: int, total: int}
 */
function manualEditLog(User $viewer, array $query = []): array
{
    /** @var array{data: array<int, array<string, mixed>>, current_page: int, last_page: int, total: int} $log */
    $log = reportsSlot($viewer, 'manualEditLog', ['tab' => 'manual-time', ...$query]);

    return $log;
}

test('an edit shows the interval before and after, the difference, who edited and why', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $entry = manualTimeEntry($organization, $alice, $project, 5400, '2026-10-21 09:00:00');

    manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Updated, [
        'before' => manualTimeSnapshot('2026-10-21 09:00:00', '2026-10-21 10:00:00', $project->id),
        'after'  => manualTimeSnapshot('2026-10-21 09:00:00', '2026-10-21 10:30:00', $project->id),
    ], '2026-10-22 08:15:00', $owner, 'Client call ran long');

    expect(manualEditLog($owner)['data'])->toBe([[
        'id'                => TimeEntryAdjustment::query()->withoutGlobalScopes()->sole()->id,
        'day'               => '2026-10-21',
        'person'            => 'Alice Dev',
        'changedAt'         => '2026-10-22T08:15:00.000Z',
        'type'              => 'edited',
        'before'            => ['startedAt' => '2026-10-21T09:00:00.000Z', 'endedAt' => '2026-10-21T10:00:00.000Z'],
        'after'             => ['startedAt' => '2026-10-21T09:00:00.000Z', 'endedAt' => '2026-10-21T10:30:00.000Z'],
        'differenceSeconds' => 1800,
        'changedBy'         => 'Olivia Owner',
        'reason'            => 'Client call ran long',
    ]]);
});

test('an added entry shows the new interval and a positive difference', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    manualTimeAdded($organization, reportsMember($organization, 'Alice Dev'), $project, 3600, '2026-10-21 14:00:00');

    $row = manualEditLog($owner)['data'][0];

    expect($row['type'])->toBe('added')
        ->and($row['before'])->toBeNull()
        ->and($row['after'])->toBe(['startedAt' => '2026-10-21T14:00:00.000Z', 'endedAt' => '2026-10-21T15:00:00.000Z'])
        ->and($row['differenceSeconds'])->toBe(3600)
        ->and($row['changedBy'])->toBe('Alice Dev');
});

test('a deleted entry is still listed with the removed interval and a negative difference', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $entry = manualTimeEntry($organization, $alice, $project, 2700, '2026-10-21 11:00:00');

    $organization->run(fn() => $entry->delete());
    manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Deleted, [
        'before' => manualTimeSnapshot('2026-10-21 11:00:00', '2026-10-21 11:45:00', $project->id),
        'after'  => [],
    ], actor: $owner);

    $row = manualEditLog($owner)['data'][0];

    expect($row['type'])->toBe('deleted')
        ->and($row['before'])->toBe(['startedAt' => '2026-10-21T11:00:00.000Z', 'endedAt' => '2026-10-21T11:45:00.000Z'])
        ->and($row['after'])->toBeNull()
        ->and($row['differenceSeconds'])->toBe(-2700);
});

test('an edit that only moves the entry to another project has no time difference', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $hermes = $organization->run(fn() => Project::factory()->create(['name' => 'Hermes']));
    $entry  = manualTimeEntry($organization, reportsMember($organization, 'Alice Dev'), $hermes, 3600);

    manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Updated, [
        'before' => manualTimeSnapshot('2026-10-21 09:00:00', '2026-10-21 10:00:00', $apollo->id),
        'after'  => manualTimeSnapshot('2026-10-21 09:00:00', '2026-10-21 10:00:00', $hermes->id),
    ]);

    $row = manualEditLog($owner)['data'][0];

    expect($row['type'])->toBe('edited')
        ->and($row['differenceSeconds'])->toBe(0);
});

test('changes are listed newest first', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $entry = manualTimeEntry($organization, $alice, $project, 3600);

    manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Updated, at: '2026-10-22 09:00:00', reason: 'first');
    manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Updated, at: '2026-10-24 09:00:00', reason: 'third');
    manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Updated, at: '2026-10-23 09:00:00', reason: 'second');

    expect(array_column(manualEditLog($owner)['data'], 'reason'))->toBe(['third', 'second', 'first']);
});

test('the period follows the day of the entry, not the day of the change', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice   = reportsMember($organization, 'Alice Dev');
    $inside  = manualTimeEntry($organization, $alice, $project, 3600, '2026-10-21 09:00:00');
    $outside = manualTimeEntry($organization, $alice, $project, 3600, '2026-10-14 09:00:00');

    manualTimeAdjustment($organization, $inside, TimeEntryAdjustmentAction::Updated, at: '2026-10-28 09:00:00', reason: 'inside');
    manualTimeAdjustment($organization, $outside, TimeEntryAdjustmentAction::Updated, at: '2026-10-21 09:00:00', reason: 'outside');

    expect(array_column(manualEditLog($owner)['data'], 'reason'))->toBe(['inside']);
});

test('an addition recorded before snapshots were stored falls back to the current interval', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $entry = manualTimeEntry($organization, reportsMember($organization, 'Alice Dev'), $project, 1800, '2026-10-21 16:00:00');

    manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Created);

    $row = manualEditLog($owner)['data'][0];

    expect($row['after'])->toBe(['startedAt' => '2026-10-21T16:00:00.000Z', 'endedAt' => '2026-10-21T16:30:00.000Z'])
        ->and($row['differenceSeconds'])->toBe(1800);
});

test('a change made by someone who deleted their account shows a deleted user', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $admin = reportsMember($organization, 'Gone Admin', DefaultOrganizationRoles::ADMIN);
    $entry = manualTimeEntry($organization, reportsMember($organization, 'Alice Dev'), $project, 3600);

    manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Updated, actor: $admin);
    $admin->delete();

    expect(manualEditLog($owner)['data'][0]['changedBy'])->toBe('Deleted user');
});

test('the tail of a split entry is listed as added', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice  = reportsMember($organization, 'Alice Dev');
    $source = manualTimeEntry($organization, $alice, $project, 3600, '2026-10-21 09:00:00');
    $tail   = manualTimeEntry($organization, $alice, $project, 3600, '2026-10-21 11:00:00');

    manualTimeAdjustment($organization, $tail, TimeEntryAdjustmentAction::Created, [
        'before' => [],
        'after'  => [...manualTimeSnapshot('2026-10-21 11:00:00', '2026-10-21 12:00:00', $project->id), 'split_from' => $source->id],
    ]);

    expect(manualEditLog($owner)['data'][0]['type'])->toBe('added');
});

test('the log is paginated 25 per page and keeps the filters across pages', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $entry = manualTimeEntry($organization, $alice, $project, 3600);

    foreach (range(1, 26) as $minute) {
        manualTimeAdjustment($organization, $entry, TimeEntryAdjustmentAction::Updated, at: sprintf('2026-10-22 09:%02d:00', $minute));
    }

    $first  = manualEditLog($owner, ['person' => [$alice->id]]);
    $second = manualEditLog($owner, ['person' => [$alice->id], 'log_page' => 2]);

    expect($first['data'])->toHaveCount(25)
        ->and($first['total'])->toBe(26)
        ->and($first['last_page'])->toBe(2)
        ->and($first['next_page_url'])->toContain('log_page=2')
        ->and($first['next_page_url'])->toContain('tab=manual-time')
        ->and($first['next_page_url'])->toContain('person')
        ->and($second['data'])->toHaveCount(1)
        ->and($second['current_page'])->toBe(2);
});

test('an invalid log page is rejected', function (mixed $page): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    actingAs($owner)
        ->get(reportsUrl($organization, ['tab' => 'manual-time', 'log_page' => $page]))
        ->assertSessionHasErrors('log_page');
})->with([0, 'abc']);

test('the log is deferred on the manual time tab only', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    manualTimeEntry($organization, reportsMember($organization, 'Alice Dev'), $project, 3600);

    $page = fn(string $tab) => actingAs($owner)->get(reportsUrl($organization, ['tab' => $tab]))->assertOk()->viewData('page');

    expect($page('manual-time')['deferredProps']['manual-time'] ?? [])->toContain('manualEditLog')
        ->and($page('overview')['props'])->not->toHaveKey('manualEditLog');
});

test('the edit log leaves out paid time off', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    manualTimeAdded($organization, $alice, $project, 3600);
    manualTimeAdjustment($organization, reportsPto($organization, $alice, '2026-10-21 09:00:00'), TimeEntryAdjustmentAction::Created, [
        'before' => [],
        'after'  => manualTimeSnapshot('2026-10-21 09:00:00', '2026-10-21 17:00:00', $project->id),
    ]);

    expect(manualEditLog($owner)['total'])->toBe(1);
});
