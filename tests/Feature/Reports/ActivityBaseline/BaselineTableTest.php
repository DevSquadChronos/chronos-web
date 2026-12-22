<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

use Tests\Support\ActivityBaselineReport;

test('the baseline rows are deferred on the Activity baseline tab and absent on every other tab', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $baselinePage = actingAs($owner)->get(ActivityBaselineReport::url($organization))->assertOk()->viewData('page');
    $overviewPage = actingAs($owner)->get(reportsUrl($organization, ['tab' => 'overview']))->assertOk()->viewData('page');

    expect($baselinePage['deferredProps']['default'] ?? [])->toContain('baseline')
        ->and($overviewPage['props'])->not->toHaveKey('baseline')
        ->and($overviewPage['deferredProps']['default'] ?? [])->not->toContain('baseline');
});

test('vs. usual is the period activity minus the usual level', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $below                                               = reportsMember($organization, 'Below');
    $within                                              = reportsMember($organization, 'Within');

    foreach ([[$below, 62], [$within, 71]] as [$person, $activity]) {
        $session = baselineSession($organization, $person);
        trackBaseline($session, '2026-10-19', 70);
        trackActivity($session, '2026-10-19 09:00', 60, $activity);
    }

    $rows = ActivityBaselineReport::rows($owner);

    expect(ActivityBaselineReport::rowOf($rows, $below))->toMatchArray(['usual' => 70, 'activity' => 62, 'vsUsual' => -8, 'low' => 62, 'high' => 78])
        ->and(ActivityBaselineReport::rowOf($rows, $within))->toMatchArray(['activity' => 71, 'vsUsual' => 1]);
});

test('rows are ordered by flagged periods, then by name, with people without a baseline last', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $people = [
        'Carla' => ['hasBaseline' => true, 'dips' => ['10:00']],
        'Ana'   => ['hasBaseline' => true, 'dips' => ['10:00', '12:00']],
        'Bruno' => ['hasBaseline' => true, 'dips' => ['10:00']],
        'Davi'  => ['hasBaseline' => false, 'dips' => ['10:00']],
    ];

    foreach ($people as $name => ['hasBaseline' => $hasBaseline, 'dips' => $dips]) {
        $session = baselineSession($organization, reportsMember($organization, $name));

        if ($hasBaseline) {
            trackBaseline($session, '2026-10-19', 70);
        }

        foreach ($dips as $start) {
            trackActivity($session, '2026-10-19 ' . $start, 10, 20);
        }
    }

    $names = array_column(ActivityBaselineReport::rows($owner), 'name');

    expect($names)->toBe(['Ana', 'Bruno', 'Carla', 'Davi', 'Olivia Owner']);
});

test('the person filter narrows the rows', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $ana                                                 = reportsMember($organization, 'Ana');
    reportsMember($organization, 'Bruno');

    $rows = ActivityBaselineReport::rows($owner, [...ActivityBaselineReport::MONDAY, 'person' => [$ana->id]]);

    expect(array_column($rows, 'name'))->toBe(['Ana']);
});

test('the team filter narrows the rows to that role', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    reportsMember($organization, 'Dev One');
    reportsMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);

    $rows = ActivityBaselineReport::rows($owner, [...ActivityBaselineReport::MONDAY, 'team' => [DefaultOrganizationRoles::MANAGER]]);

    expect(array_column($rows, 'name'))->toBe(['Pat Manager']);
});

test('the project filter only counts activity tracked on those projects', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $other                                                                     = $organization->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    $ana                                                                       = reportsMember($organization, 'Ana');
    attachToProject($organization, $apollo, $ana);
    reportsTrack($organization, $ana, $apollo, '2026-10-19 09:00:00');

    trackActivity(baselineSession($organization, $ana, $apollo), '2026-10-19 09:00', 10, 80);
    trackActivity(baselineSession($organization, $ana, $other), '2026-10-19 10:00', 10, 20);

    $row = ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($owner, [...ActivityBaselineReport::MONDAY, 'project' => [$apollo->id]]), $ana);

    expect($row['activity'])->toBe(80);
});

test('a product manager only sees the people of their projects', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $manager                                                = reportsMember($organization, 'Paula PM', DefaultOrganizationRoles::MANAGER);
    $peer                                                   = reportsMember($organization, 'Peer');
    reportsMember($organization, 'Stranger');
    attachToProject($organization, $apollo, $manager);
    attachToProject($organization, $apollo, $peer);

    $names = array_column(ActivityBaselineReport::rows($manager, ActivityBaselineReport::MONDAY, $organization), 'name');

    expect($names)->toContain('Peer')
        ->and($names)->not->toContain('Stranger');
});

test('a product manager only gets a peer\'s activity from the manager\'s own projects', function (): void {
    ['organization' => $organization, 'project' => $apollo] = reportsOrganization();
    $zeus                                                   = $organization->run(fn() => Project::factory()->create(['name' => 'Zeus']));
    $manager                                                = reportsMember($organization, 'Paula PM', DefaultOrganizationRoles::MANAGER);
    $peer                                                   = reportsMember($organization, 'Peer');
    attachToProject($organization, $apollo, $manager);
    attachToProject($organization, $apollo, $peer);
    attachToProject($organization, $zeus, $peer);

    trackActivity(baselineSession($organization, $peer, $apollo), '2026-10-19 09:00', 30, 70);
    trackActivity(baselineSession($organization, $peer, $zeus), '2026-10-19 10:00', 30, 20);

    $row = ActivityBaselineReport::rowOf(ActivityBaselineReport::rows($manager, ActivityBaselineReport::MONDAY, $organization), $peer);

    expect($row['activity'])->toBe(70);
});

test('a project nobody is on has no baseline rows', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();
    $project                                             = $organization->run(fn() => Project::factory()->create());

    expect(ActivityBaselineReport::rows($owner, ['project' => [$project->id]]))->toBeEmpty();
});
