<?php

declare(strict_types = 1);

use App\Models\JiraTask;
use App\Models\Project;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

test('a task over its estimate shows the estimate, the difference and how far over it went', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    estimateTask($organization, $project, 'CHR-418', 8, 21 * ESTIMATE_HOUR);

    $row = estimatesProps($owner)['rows'][0];

    expect($row)->toMatchArray([
        'key'               => 'CHR-418',
        'taskKey'           => 'CHR-418',
        'label'             => 'CHR-418 title',
        'project'           => ['id' => $project->id, 'name' => 'Apollo'],
        'taskCount'         => 1,
        'points'            => 8,
        'estimatedSeconds'  => 16 * ESTIMATE_HOUR,
        'trackedSeconds'    => 21 * ESTIMATE_HOUR,
        'differenceSeconds' => 5 * ESTIMATE_HOUR,
        'deviation'         => 31,
        'accuracy'          => 'over',
    ]);
});

test('accuracy is on plan within fifteen percent either way and under below it', function (float $points, int $trackedSeconds, int $deviation, string $accuracy): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    estimateTask($organization, $project, 'CHR-1', $points, $trackedSeconds);

    expect(estimatesProps($owner)['rows'][0])->toMatchArray(['deviation' => $deviation, 'accuracy' => $accuracy]);
})->with([
    'ten percent under'   => [5, 9 * ESTIMATE_HOUR, -10, 'on_plan'],
    'exactly 15% over'    => [10, 23 * ESTIMATE_HOUR, 15, 'on_plan'],
    'exactly 15% under'   => [10, 17 * ESTIMATE_HOUR, -15, 'on_plan'],
    '38% under'           => [4, 5 * ESTIMATE_HOUR, -38, 'under'],
    'nothing tracked yet' => [3, 0, -100, 'under'],
]);

test('the totals add every task and show the overall percent of estimate', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    estimateTask($organization, $project, 'CHR-1', 8, 21 * ESTIMATE_HOUR);
    estimateTask($organization, $project, 'CHR-2', 12, 25 * ESTIMATE_HOUR);

    expect(estimatesProps($owner)['total'])->toBe([
        'taskCount'         => 2,
        'points'            => 20,
        'estimatedSeconds'  => 40 * ESTIMATE_HOUR,
        'trackedSeconds'    => 46 * ESTIMATE_HOUR,
        'differenceSeconds' => 6 * ESTIMATE_HOUR,
        'percentOfEstimate' => 115,
    ]);
});

test('tasks are listed by their key in natural order', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    estimateTask($organization, $project, 'CHR-10', 1);
    estimateTask($organization, $project, 'API-3', 1);
    estimateTask($organization, $project, 'CHR-9', 1);

    expect(array_column(estimatesProps($owner)['rows'], 'key'))->toBe(['API-3', 'CHR-9', 'CHR-10']);
});

test('only tasks completed inside the period are counted', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    estimateTask($organization, $project, 'IN-1', 1);
    estimateTask($organization, $project, 'BEFORE-1', 1, attributes: ['completed_at' => CarbonImmutable::parse('2026-10-18 23:00:00', 'UTC')]);
    estimateTask($organization, $project, 'AFTER-1', 1, attributes: ['completed_at' => CarbonImmutable::parse('2026-10-26 01:00:00', 'UTC')]);
    estimateTask($organization, $project, 'OPEN-1', 1, attributes: ['completed_at' => null]);

    expect(array_column(estimatesProps($owner)['rows'], 'key'))->toBe(['IN-1']);
});

test('tasks without points stay out of the rows and totals but are counted', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    estimateTask($organization, $project, 'CHR-1', 2, ESTIMATE_HOUR);
    estimateTask($organization, $project, 'CHR-2', null, 5 * ESTIMATE_HOUR);
    estimateTask($organization, $project, 'CHR-3', 0, 5 * ESTIMATE_HOUR);

    $estimates = estimatesProps($owner);

    expect(array_column($estimates['rows'], 'key'))->toBe(['CHR-1'])
        ->and($estimates['total']['trackedSeconds'])->toBe(ESTIMATE_HOUR)
        ->and($estimates['unpointedCount'])->toBe(2);
});

test('a jira project that is not linked to a chronos project is left out', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $organization->run(fn() => JiraTask::factory()->completed(CarbonImmutable::parse('2026-10-21 12:00:00', 'UTC'))->create(['estimate_points' => 3]));

    expect(estimatesProps($owner))->toMatchArray(['rows' => [], 'unpointedCount' => 0]);
});

test('tracked time counts every entry on the task, including those before the period and by anyone', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice    = reportsMember($organization, 'Alice Dev');
    $jiraTask = estimateTask($organization, $project, 'CHR-1', 2, ESTIMATE_HOUR);
    estimateTrack($organization, $jiraTask, 2 * ESTIMATE_HOUR, $alice, '2026-09-01 10:00:00');

    expect(estimatesProps($owner)['rows'][0]['trackedSeconds'])->toBe(3 * ESTIMATE_HOUR);
});

test('the estimates are only built on the estimates tab', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    estimateTask($organization, $project, 'CHR-1', 2, ESTIMATE_HOUR);

    $props = reportsProps($owner, ['tab' => 'overview']);

    expect($props['estimates'] ?? null)->toBeNull()
        ->and($props['estimateGroup']->value)->toBe('sprint');
});

test('the project filter keeps only that project tasks', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $other = $organization->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    estimateTask($organization, $project, 'APO-1', 1);
    estimateTask($organization, $other, 'BOR-1', 1);

    expect(array_column(estimatesProps($owner, ['project' => [$other->id]])['rows'], 'key'))->toBe(['BOR-1']);
});

test('the person filter picks the tasks they worked on and keeps everyone time on them', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $bob   = reportsMember($organization, 'Bob Dev');

    $shared = estimateTask($organization, $project, 'CHR-1', 2, ESTIMATE_HOUR, trackedBy: $alice);
    estimateTrack($organization, $shared, 3 * ESTIMATE_HOUR, $bob);
    estimateTask($organization, $project, 'CHR-2', 2, ESTIMATE_HOUR, trackedBy: $bob);
    estimateTask($organization, $project, 'CHR-3', 2);

    $rows = estimatesProps($owner, ['person' => [$alice->id]])['rows'];

    expect(array_column($rows, 'key'))->toBe(['CHR-1'])
        ->and($rows[0]['trackedSeconds'])->toBe(4 * ESTIMATE_HOUR);
});

test('a product manager only sees tasks of projects they can see', function (): void {
    ['organization' => $organization, 'project' => $shared] = reportsOrganization();

    $manager = reportsMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    $manager->update(['current_organization_id' => $organization->id]);
    attachToProject($organization, $shared, $manager);
    $other = $organization->run(fn() => Project::factory()->create(['name' => 'Hidden']));

    estimateTask($organization, $shared, 'APO-1', 1);
    estimateTask($organization, $other, 'HID-1', 1);

    expect(array_column(estimatesProps($manager)['rows'], 'key'))->toBe(['APO-1'])
        ->and(array_column(estimatesProps($manager, ['project' => [$other->id]])['rows'], 'key'))->toBe(['APO-1']);
});

test('a developer cannot open the estimates', function (): void {
    ['organization' => $organization] = reportsOrganization();

    actingAs(activeMemberOf($organization))->get(reportsUrl($organization, ['tab' => 'estimates']))->assertForbidden();
});

test('an unknown grouping is refused', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    actingAs($owner)
        ->get(reportsUrl($organization, ['tab' => 'estimates', 'estimate_group' => 'bogus']))
        ->assertSessionHasErrors('estimate_group');
});

test('sprint is the default grouping, ordered by sprint start with tasks outside a sprint last', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $sprint = fn(int $number, string $start) => ['sprint_jira_id' => (string) $number, 'sprint_name' => "Sprint {$number}", 'sprint_started_at' => CarbonImmutable::parse($start, 'UTC')];

    estimateTask($organization, $project, 'CHR-1', 4, 10 * ESTIMATE_HOUR, $sprint(43, '2026-10-20'));
    estimateTask($organization, $project, 'CHR-2', 2, 3 * ESTIMATE_HOUR, $sprint(41, '2026-09-22'));
    estimateTask($organization, $project, 'CHR-3', 3, 6 * ESTIMATE_HOUR, $sprint(41, '2026-09-22'));
    estimateTask($organization, $project, 'CHR-4', 1, ESTIMATE_HOUR);
    estimateTask($organization, $project, 'CHR-5', 5, 9 * ESTIMATE_HOUR, $sprint(42, '2026-10-06'));

    $estimates = reportsProps($owner, ['tab' => 'estimates'])['estimates'];

    expect($estimates['group'])->toBe('sprint')
        ->and(array_column($estimates['rows'], 'label'))->toBe(['Sprint 41', 'Sprint 42', 'Sprint 43', 'No sprint'])
        ->and(array_column($estimates['rows'], 'key'))->toBe(['41', '42', '43', ''])
        ->and($estimates['rows'][0])->toMatchArray([
            'taskKey'          => null,
            'project'          => null,
            'taskCount'        => 2,
            'points'           => 5,
            'estimatedSeconds' => 10 * ESTIMATE_HOUR,
            'trackedSeconds'   => 9 * ESTIMATE_HOUR,
            'deviation'        => -10,
            'accuracy'         => 'on_plan',
        ]);
});

test('two sprints with the same name on different boards stay apart', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    estimateTask($organization, $project, 'WEB-1', 1, attributes: ['sprint_jira_id' => '7', 'sprint_name' => 'Sprint 1', 'sprint_started_at' => CarbonImmutable::parse('2026-10-01', 'UTC')]);
    estimateTask($organization, $project, 'API-1', 1, attributes: ['sprint_jira_id' => '9', 'sprint_name' => 'Sprint 1', 'sprint_started_at' => CarbonImmutable::parse('2026-10-08', 'UTC')]);

    expect(array_column(estimatesProps($owner, ['estimate_group' => 'sprint'])['rows'], 'key'))->toBe(['7', '9']);
});

test('grouping by epic orders epics by name with tasks outside an epic last and keeps the totals', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    estimateTask($organization, $project, 'CHR-1', 8, 21 * ESTIMATE_HOUR, ['epic_key' => 'CHR-100', 'epic_name' => 'Reports']);
    estimateTask($organization, $project, 'CHR-2', 2, 4 * ESTIMATE_HOUR, ['epic_key' => 'CHR-200', 'epic_name' => 'Auth']);
    estimateTask($organization, $project, 'CHR-3', 3, 5 * ESTIMATE_HOUR, ['epic_key' => 'CHR-100', 'epic_name' => 'Reports']);
    estimateTask($organization, $project, 'CHR-4', 1, ESTIMATE_HOUR);

    $byEpic = estimatesProps($owner, ['estimate_group' => 'epic']);
    $byTask = estimatesProps($owner, ['estimate_group' => 'task']);

    expect(array_column($byEpic['rows'], 'label'))->toBe(['Auth', 'Reports', 'No epic'])
        ->and(array_column($byEpic['rows'], 'taskCount'))->toBe([1, 2, 1])
        ->and($byEpic['rows'][1])->toMatchArray(['points' => 11, 'trackedSeconds' => 26 * ESTIMATE_HOUR, 'deviation' => 18, 'accuracy' => 'over'])
        ->and($byEpic['total'])->toBe($byTask['total']);
});
