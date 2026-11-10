<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Support\DefaultOrganizationRoles;

test('team options are the roles with the number of active people holding each', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    reportsMember($organization, 'Dev One');
    reportsMember($organization, 'Dev Two');
    reportsMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    $gone = reportsMember($organization, 'Gone Dev');
    $organization->users()->updateExistingPivot($gone->id, ['deactivated_at' => now()]);

    $options = collect(reportsProps($owner)['teamOptions'])->keyBy('value');

    expect($options->keys()->all())->toEqualCanonicalizing([
        DefaultOrganizationRoles::OWNER,
        DefaultOrganizationRoles::ADMIN,
        DefaultOrganizationRoles::MANAGER,
        DefaultOrganizationRoles::MEMBER,
    ])
        ->and($options[DefaultOrganizationRoles::OWNER]['count'])->toBe(1)
        ->and($options[DefaultOrganizationRoles::ADMIN]['count'])->toBe(0)
        ->and($options[DefaultOrganizationRoles::MANAGER]['count'])->toBe(1)
        ->and($options[DefaultOrganizationRoles::MEMBER]['count'])->toBe(2)
        ->and($options[DefaultOrganizationRoles::MEMBER]['label'])->toBe('Developer');
});

test('selecting a team narrows the people to that role', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    reportsMember($organization, 'Dev One');
    reportsMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);

    $props = reportsProps($owner, ['team' => [DefaultOrganizationRoles::MANAGER]]);

    expect($props['filters']['teams'])->toBe([DefaultOrganizationRoles::MANAGER])
        ->and(reportsOfferedPeople($props))->toBe(['Pat Manager'])
        ->and($props['hasPeople'])->toBeTrue();
});

test('a team slug that does not exist is dropped', function (): void {
    ['owner' => $owner] = reportsOrganization();

    $props = reportsProps($owner, ['team' => ['engineering']]);

    expect($props['filters']['teams'])->toBe([])
        ->and(reportsOfferedPeople($props))->toBe(['Olivia Owner']);
});

test('selecting a project keeps only people who tracked time on it inside the period', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $tracked  = reportsMember($organization, 'Tracked Dev');
    $assigned = reportsMember($organization, 'Assigned Dev');
    $removed  = reportsMember($organization, 'Removed Dev');
    $early    = reportsMember($organization, 'Early Dev');
    $deleted  = reportsMember($organization, 'Deleted Dev');

    attachToProject($organization, $project, $tracked);
    attachToProject($organization, $project, $assigned);
    attachToProject($organization, $project, $early);
    attachToProject($organization, $project, $deleted);

    reportsTrack($organization, $tracked, $project);
    reportsTrack($organization, $removed, $project);
    reportsTrack($organization, $early, $project, '2026-10-10 10:00:00');
    reportsTrack($organization, $deleted, $project);
    $organization->run(fn() => App\Models\TimeEntry::query()->where('user_id', $deleted->id)->delete());

    $props = reportsProps($owner, ['project' => [$project->id]]);

    expect($props['filters']['projects'])->toBe([(string) $project->id])
        ->and(reportsOfferedPeople($props))->toEqualCanonicalizing(['Tracked Dev', 'Removed Dev'])
        ->and($props['hasPeople'])->toBeTrue();
});

test('team, person and project filters combine', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $dev     = reportsMember($organization, 'Dev One');
    $manager = reportsMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);

    reportsTrack($organization, $dev, $project);
    reportsTrack($organization, $manager, $project);

    $props = reportsProps($owner, [
        'team'    => [DefaultOrganizationRoles::MANAGER],
        'project' => [$project->id],
        'person'  => [$manager->id],
    ]);

    expect(reportsOfferedPeople($props))->toBe(['Pat Manager'])
        ->and($props['filters']['people'])->toBe([(string) $manager->id]);
});

test('a selected person who falls outside the other filters is dropped', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $dev = reportsMember($organization, 'Dev One');
    reportsMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);

    $props = reportsProps($owner, ['team' => [DefaultOrganizationRoles::MANAGER], 'person' => [$dev->id]]);

    expect($props['filters']['people'])->toBe([]);
});

test('a selected person stays selected when a project they did not track time on is picked', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $idle    = reportsMember($organization, 'Idle Dev');
    $tracked = reportsMember($organization, 'Tracked Dev');

    reportsTrack($organization, $tracked, $project);

    $props = reportsProps($owner, ['person' => [$idle->id], 'project' => [$project->id]]);

    expect($props['filters']['people'])->toBe([(string) $idle->id])
        ->and($props['filters']['projects'])->toBe([(string) $project->id])
        ->and(reportsOfferedPeople($props))->toContain('Idle Dev')
        ->and($props['hasPeople'])->toBeFalse();
});

test('a selected person who tracked time on the picked project is the only one listed', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $dev   = reportsMember($organization, 'Dev One');
    $other = reportsMember($organization, 'Dev Two');

    reportsTrack($organization, $dev, $project);
    reportsTrack($organization, $other, $project);

    $props = reportsProps($owner, ['person' => [$dev->id], 'project' => [$project->id]]);

    expect($props['filters']['people'])->toBe([(string) $dev->id])
        ->and($props['hasPeople'])->toBeTrue();
});

test('no one matches when nobody tracked time on the selected project in the period', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    reportsTrack($organization, reportsMember($organization, 'Dev One'), $project, '2026-10-10 10:00:00');

    $props = reportsProps($owner, ['project' => [$project->id]]);

    expect($props['hasPeople'])->toBeFalse()
        ->and(reportsOfferedPeople($props))->toBeEmpty();
});

test('project and person options keep the dashboard shape without a client', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $organization->run(fn() => Project::factory()->create(['name' => 'Zeus']));

    $props = reportsProps($owner);

    expect(array_map(fn(array $option) => array_keys($option), $props['projectOptions']))->each->toBe(['value', 'label'])
        ->and(array_column($props['projectOptions'], 'label'))->toBe(['Apollo', 'Zeus'])
        ->and($props['personOptions']['active'][0])->toHaveKeys(['value', 'label', 'avatar', 'role']);
});

test('each person option carries the role of that person', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    reportsMember($organization, 'Dev One');
    reportsMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    $gone = reportsMember($organization, 'Gone Admin', DefaultOrganizationRoles::ADMIN);
    $organization->users()->updateExistingPivot($gone->id, ['deactivated_at' => now()]);

    $props = reportsProps($owner);

    expect(collect($props['personOptions']['active'])->pluck('role', 'label')->all())->toBe([
        'Dev One'      => 'Developer',
        'Olivia Owner' => 'Owner',
        'Pat Manager'  => 'Product Manager',
    ])
        ->and(collect($props['personOptions']['deactivated'])->pluck('role', 'label')->all())->toBe(['Gone Admin' => 'Workspace Admin']);
});

test('on the Today tab a project offers only its current members, not who tracked time in the period', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $member   = reportsMember($organization, 'Member Dev');
    $assigned = reportsMember($organization, 'Assigned Dev');
    $outsider = reportsMember($organization, 'Outsider Dev');

    attachToProject($organization, $project, $member);
    attachToProject($organization, $project, $assigned);

    reportsTrack($organization, $member, $project);
    reportsTrack($organization, $outsider, $project);

    $props = reportsProps($owner, ['tab' => 'today', 'project' => [$project->id]]);

    expect(reportsOfferedPeople($props))->toEqualCanonicalizing(['Member Dev', 'Assigned Dev'])
        ->and($props['hasPeople'])->toBeTrue();
});
