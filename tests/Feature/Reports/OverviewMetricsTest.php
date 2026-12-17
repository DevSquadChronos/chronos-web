<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;

test('people are every resolved member, including those without time, with name, avatar and role', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    reportsMember($organization, 'Ada Admin', DefaultOrganizationRoles::ADMIN);
    $dan = reportsMember($organization, 'Dan Gone');
    $organization->users()->updateExistingPivot($dan->id, ['deactivated_at' => now()]);
    $alice->update(['avatar' => 'https://example.com/alice.png']);

    reportsTrack($organization, $alice, $project, '2026-10-20 09:00:00', 3600);

    $people     = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week']));
    $memberRole = $organization->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->value('name'));
    $adminRole  = $organization->run(fn() => Role::query()->where('slug', DefaultOrganizationRoles::ADMIN)->value('name'));

    expect(array_keys($people))->toEqualCanonicalizing(['Olivia Owner', 'Alice Dev', 'Ada Admin'])
        ->and($people['Alice Dev']['id'])->toBe($alice->id)
        ->and($people['Alice Dev']['avatar'])->toBe('https://example.com/alice.png')
        ->and($people['Alice Dev']['role'])->toBe($memberRole)
        ->and($people['Ada Admin']['role'])->toBe($adminRole)
        ->and($people['Ada Admin']['trackedSeconds'])->toBe(0)
        ->and(array_keys(reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week', 'person' => [$dan->id]]))))->toBe(['Dan Gone']);
});

test('tracked, idle and manual time match the dashboard rules with percentages rounded half up', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    reportsTrack($organization, $alice, $project, '2026-10-19 09:00:00', 28800);
    addedByHand($organization, reportsTrack($organization, $alice, $project, '2026-10-20 09:00:00', 7200, ['manually_adjusted_at' => now()]));
    reportsSamples($organization, reportsSession($organization, $alice, $project), '2026-10-19 10:00:00', mouse: 0, keyboard: 0, count: 45);

    $people = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week']));

    expect($people['Alice Dev'])->toMatchArray([
        'trackedSeconds' => 36000,
        'idleSeconds'    => 2700,
        'manualSeconds'  => 7200,
        'idlePercent'    => 8,
        'manualPercent'  => 20,
    ])->and($people['Olivia Owner'])->toMatchArray([
        'trackedSeconds'  => 0,
        'idlePercent'     => 0,
        'manualPercent'   => 0,
        'activityPercent' => null,
    ]);
});

test('activity is weighted by tracked time per day and leaves out days without samples', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $bob     = reportsMember($organization, 'Bob Dev');
    $session = reportsSession($organization, $bob, $project);

    reportsTrack($organization, $bob, $project, '2026-10-19 09:00:00', 28800);
    reportsTrack($organization, $bob, $project, '2026-10-20 09:00:00', 14400);
    addedByHand($organization, reportsTrack($organization, $bob, $project, '2026-10-21 09:00:00', 7200, ['manually_adjusted_at' => now()]));
    reportsSamples($organization, $session, '2026-10-19 10:00:00', mouse: 70, count: 3);
    reportsSamples($organization, $session, '2026-10-20 10:00:00', mouse: 60, count: 3);

    $overview = reportsOverview($owner, ['period' => 'last-week']);
    $bobRow   = reportsOverviewPeople($overview)['Bob Dev'];

    expect($bobRow['activityPercent'])->toBe(67)
        ->and(array_column($overview['days'], 'date'))->toBe(['2026-10-19', '2026-10-20', '2026-10-21', '2026-10-22', '2026-10-23', '2026-10-24', '2026-10-25'])
        ->and(array_column($overview['days'], 'isWeekend'))->toBe([false, false, false, false, false, true, true])
        ->and(array_column($bobRow['days'], 'seconds'))->toBe([28800, 14400, 7200, 0, 0, 0, 0]);
});

test('totals sum every person and weight activity across all their days', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $carl = reportsMember($organization, 'Carl Dev');
    $dina = reportsMember($organization, 'Dina Dev');

    addedByHand($organization, reportsTrack($organization, $carl, $project, '2026-10-19 09:00:00', 36000, ['manually_adjusted_at' => now()]));
    reportsSamples($organization, reportsSession($organization, $carl, $project), '2026-10-19 10:00:00', mouse: 80);

    $dinaSession = reportsSession($organization, $dina, $project);

    foreach (['19', '20', '21', '22', '23'] as $day) {
        reportsTrack($organization, $dina, $project, "2026-10-{$day} 09:00:00", 21600);
        reportsSamples($organization, $dinaSession, "2026-10-{$day} 10:00:00", mouse: 60);
    }

    reportsSamples($organization, $dinaSession, '2026-10-23 11:00:00', mouse: 0, keyboard: 0, count: 90);

    $totals = reportsOverview($owner, ['period' => 'last-week'])['totals'];

    expect($totals)->toMatchArray([
        'trackedSeconds' => 144000,
        'idleSeconds'    => 5532,
        'manualSeconds'  => 36000,
        'idlePercent'    => 4,
        'manualPercent'  => 25,
    ])->and($totals['activityPercent'])->toBeInt();
});

test('totals activity weights 10h at 80% and 30h at 60% to 65%', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $carl = reportsMember($organization, 'Carl Dev');
    $dina = reportsMember($organization, 'Dina Dev');

    reportsTrack($organization, $carl, $project, '2026-10-19 09:00:00', 36000);
    reportsSamples($organization, reportsSession($organization, $carl, $project), '2026-10-19 10:00:00', mouse: 80);

    $dinaSession = reportsSession($organization, $dina, $project);

    foreach (['19', '20', '21', '22', '23'] as $day) {
        reportsTrack($organization, $dina, $project, "2026-10-{$day} 09:00:00", 21600);
        reportsSamples($organization, $dinaSession, "2026-10-{$day} 10:00:00", mouse: 60);
    }

    expect(reportsOverview($owner, ['period' => 'last-week'])['totals']['activityPercent'])->toBe(65);
});

test('a team filter narrows people and totals, and the counts back the summary cards', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $eve  = reportsMember($organization, 'Eve Dev');
    $finn = reportsMember($organization, 'Finn Dev');
    $gus  = reportsMember($organization, 'Gus Dev');
    $ada  = reportsMember($organization, 'Ada Admin', DefaultOrganizationRoles::ADMIN);

    reportsTrack($organization, $eve, $project, '2026-10-19 00:30:00', 129600);
    addedByHand($organization, reportsTrack($organization, $eve, $project, '2026-10-20 09:00:00', 14400, ['manually_adjusted_at' => now()]));
    reportsTrack($organization, $finn, $project, '2026-10-19 00:30:00', 36000);
    reportsTrack($organization, $gus, $project, '2026-10-19 00:30:00', 172800);
    reportsTrack($organization, $ada, $project, '2026-10-19 00:30:00', 3600);

    $overview = reportsOverview($owner, ['period' => 'last-week', 'team' => [DefaultOrganizationRoles::MEMBER]]);
    $people   = reportsOverviewPeople($overview);

    expect(array_keys($people))->toEqualCanonicalizing(['Eve Dev', 'Finn Dev', 'Gus Dev'])
        ->and($people['Eve Dev'])->toMatchArray(['manualSeconds' => 14400, 'manualPercent' => 10])
        ->and($overview['totals'])->toMatchArray([
            'trackedSeconds' => 352800,
            'manualSeconds'  => 14400,
            'belowCount'     => 1,
            'aboveCount'     => 1,
            'flaggedCount'   => 2,
        ]);

    $everyone = reportsOverview($owner, ['period' => 'last-week'])['totals'];

    expect($everyone['trackedSeconds'])->toBe(356400)
        ->and($everyone['belowCount'])->toBe(3)
        ->and($everyone['aboveCount'])->toBe(1);
});

test('meeting time is measured per person inside tracked time and summed in the totals', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $bob   = reportsMember($organization, 'Bob Dev');

    reportsTrack($organization, $alice, $project, '2026-10-19 09:00:00', 28800);
    reportsTrack($organization, $bob, $project, '2026-10-20 09:00:00', 7200);

    reportsMeetingSamples($organization, reportsSession($organization, $alice, $project), '2026-10-19 10:00:00', 30);
    reportsMeetingSamples($organization, reportsSession($organization, $bob, $project), '2026-10-20 10:00:00', 10);
    reportsMeetingSamples($organization, reportsSession($organization, $bob, $project), '2026-10-22 10:00:00', 10);

    $overview = reportsOverview($owner, ['period' => 'last-week']);
    $people   = reportsOverviewPeople($overview);

    expect($people['Alice Dev']['meetingSeconds'])->toBe(1800)
        ->and($people['Bob Dev']['meetingSeconds'])->toBe(600)
        ->and($people['Olivia Owner']['meetingSeconds'])->toBe(0)
        ->and($overview['totals']['meetingSeconds'])->toBe(2400);
});

test('the project filter narrows meeting time to sessions on that project', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $alice  = reportsMember($organization, 'Alice Dev');
    $hidden = $organization->run(fn() => Project::factory()->create(['name' => 'Hidden']));

    reportsTrack($organization, $alice, $apollo, '2026-10-19 09:00:00', 3600);
    reportsTrack($organization, $alice, $hidden, '2026-10-19 12:00:00', 3600);

    reportsMeetingSamples($organization, reportsSession($organization, $alice, $apollo), '2026-10-19 09:10:00', 6);
    reportsMeetingSamples($organization, reportsSession($organization, $alice, $hidden), '2026-10-19 12:10:00', 9);

    $people = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week', 'project' => [$apollo->id]]));

    expect($people['Alice Dev']['meetingSeconds'])->toBe(360);
});

test('meeting percent is the share of tracked time spent in meetings and is zero without tracked time', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');

    reportsTrack($organization, $alice, $project, '2026-10-19 09:00:00', 14400);
    reportsMeetingSamples($organization, reportsSession($organization, $alice, $project), '2026-10-19 09:30:00', 60);

    $people = reportsOverviewPeople(reportsOverview($owner, ['period' => 'last-week']));

    expect($people['Alice Dev'])->toMatchArray(['meetingSeconds' => 3600, 'meetingPercent' => 25])
        ->and($people['Olivia Owner'])->toMatchArray(['trackedSeconds' => 0, 'meetingSeconds' => 0, 'meetingPercent' => 0]);
});

test('the totals share divides summed meeting time by summed tracked time instead of averaging the people', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $alice = reportsMember($organization, 'Alice Dev');
    $bob   = reportsMember($organization, 'Bob Dev');

    reportsTrack($organization, $alice, $project, '2026-10-19 09:00:00', 14400);
    reportsTrack($organization, $bob, $project, '2026-10-20 09:00:00', 3600);

    reportsMeetingSamples($organization, reportsSession($organization, $alice, $project), '2026-10-19 09:30:00', 60);
    reportsMeetingSamples($organization, reportsSession($organization, $bob, $project), '2026-10-20 09:10:00', 30);

    $totals = reportsOverview($owner, ['period' => 'last-week'])['totals'];

    expect($totals)->toMatchArray(['trackedSeconds' => 18000, 'meetingSeconds' => 5400, 'meetingPercent' => 30]);
});
