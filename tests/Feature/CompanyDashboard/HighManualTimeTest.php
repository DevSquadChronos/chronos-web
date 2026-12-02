<?php

declare(strict_types = 1);

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

/** @return array{period: string, start: string, end: string} */
function lastWeekRange(): array
{
    return ['period' => 'range', 'start' => '2026-10-19', 'end' => '2026-10-25'];
}

/**
 * @param array<string, string> $query
 * @return array{total: int, people: list<array{userId: int, name: string, avatar: ?string, manualSeconds: int, trackedSeconds: int, share: float}>}
 */
function highManualTime(User $owner, array $query = []): array
{
    /** @var array{highManualTime: array{total: int, people: list<array{userId: int, name: string, avatar: ?string, manualSeconds: int, trackedSeconds: int, share: float}>}} $slot */
    $slot = companyDashboardSlot($owner, 'needsAttention', [...lastWeekRange(), ...$query]);

    return $slot['highManualTime'];
}

function seedManualShare(Organization $organization, Project $project, User $user, int $trackedHours, int $manualHours): void
{
    manualTimeEntry($organization, $user, $project, $trackedHours * 3600);
    manualTimeAdded($organization, $user, $project, $manualHours * 3600);
}

test('a person above the limit is listed with their share and hours, one at or below it is not', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    seedManualShare($organization, $project, reportsMember($organization, 'Alice Dev'), trackedHours: 28, manualHours: 12);
    seedManualShare($organization, $project, reportsMember($organization, 'Bruno Dev'), trackedHours: 9, manualHours: 1);
    manualTimeEntry($organization, reportsMember($organization, 'Caio Dev'), $project, 8 * 3600);

    $alert = highManualTime($owner);

    expect($alert['total'])->toBe(1)
        ->and($alert['people'])->toHaveCount(1)
        ->and($alert['people'][0]['name'])->toBe('Alice Dev')
        ->and($alert['people'][0]['share'])->toEqual(30.0)
        ->and($alert['people'][0]['manualSeconds'])->toBe(12 * 3600)
        ->and($alert['people'][0]['trackedSeconds'])->toBe(40 * 3600);
});

test('nobody is listed when no one is above the limit', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    seedManualShare($organization, $project, reportsMember($organization, 'Alice Dev'), trackedHours: 9, manualHours: 1);

    expect(highManualTime($owner))->toBe(['total' => 0, 'people' => []]);
});

test('deleted entries, split tails and entries outside the period are not manual time', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice   = reportsMember($organization, 'Alice Dev');
    $source  = manualTimeEntry($organization, $alice, $project, 9 * 3600);
    $tail    = manualTimeEntry($organization, $alice, $project, 5 * 3600, '2026-10-22 09:00:00');
    $removed = manualTimeAdded($organization, $alice, $project, 5 * 3600, '2026-10-23 09:00:00');

    manualTimeAdjustment($organization, $tail, TimeEntryAdjustmentAction::Created, [
        'before' => [],
        'after'  => [...manualTimeSnapshot('2026-10-22 09:00:00', '2026-10-22 14:00:00', $project->id), 'split_from' => $source->id],
    ]);
    $organization->run(fn() => $removed->delete());
    manualTimeAdjustment($organization, $removed, TimeEntryAdjustmentAction::Deleted, [
        'before' => manualTimeSnapshot('2026-10-23 09:00:00', '2026-10-23 14:00:00', $project->id),
        'after'  => [],
    ]);
    manualTimeAdded($organization, $alice, $project, 5 * 3600, '2026-10-12 09:00:00');

    expect(highManualTime($owner))->toBe(['total' => 0, 'people' => []]);
});

test('only the five highest shares are listed while the total counts everyone flagged', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    foreach (range(2, 8) as $manualHours) {
        seedManualShare($organization, $project, reportsMember($organization, "Person {$manualHours}"), trackedHours: 9, manualHours: $manualHours);
    }

    $alert = highManualTime($owner);

    expect($alert['total'])->toBe(7)
        ->and(array_column($alert['people'], 'name'))->toBe(['Person 8', 'Person 7', 'Person 6', 'Person 5', 'Person 4']);
});

test('the role filter limits the list to people in that role', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    seedManualShare($organization, $project, reportsMember($organization, 'Alice Dev'), trackedHours: 9, manualHours: 3);
    seedManualShare($organization, $project, reportsMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER), trackedHours: 9, manualHours: 4);

    expect(array_column(highManualTime($owner)['people'], 'name'))->toBe(['Pat Manager', 'Alice Dev'])
        ->and(array_column(highManualTime($owner, ['role' => DefaultOrganizationRoles::MEMBER])['people'], 'name'))->toBe(['Alice Dev']);
});

test('the list matches the high manual rows of the Manual Time report for the same dates', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    seedManualShare($organization, $project, reportsMember($organization, 'Alice Dev'), trackedHours: 9, manualHours: 3);
    seedManualShare($organization, $project, reportsMember($organization, 'Bruno Dev'), trackedHours: 20, manualHours: 1);
    $former = reportsMember($organization, 'Former Dev');
    seedManualShare($organization, $project, $former, trackedHours: 2, manualHours: 6);
    $organization->users()->updateExistingPivot($former->id, ['deactivated_at' => now()]);

    /** @var array{rows: list<array<string, mixed>>} $summary */
    $summary    = reportsSlot($owner, 'manualTimeSummary', ['tab' => 'manual-time', ...lastWeekRange()]);
    $reportRows = collect($summary['rows'])
        ->where('isHighManual', true)
        ->map(fn(array $row) => [$row['userId'], $row['share'], $row['manualSeconds'], $row['trackedSeconds']])
        ->values()
        ->all();

    $dashboardRows = collect(highManualTime($owner)['people'])
        ->map(fn(array $person) => [$person['userId'], $person['share'], $person['manualSeconds'], $person['trackedSeconds']])
        ->all();

    expect($dashboardRows)->toEqual($reportRows)
        ->and(array_column(highManualTime($owner)['people'], 'name'))->toBe(['Alice Dev']);
});
