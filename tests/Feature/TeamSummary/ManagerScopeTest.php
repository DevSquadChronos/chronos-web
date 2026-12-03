<?php

declare(strict_types = 1);

use App\Enums\TeamSummaryFlag;
use App\Models\Organization;
use App\Models\Project;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Notification;

beforeEach(fn() => Notification::fake());

test('a manager only sees members of the projects they belong to', function (): void {
    ['organization' => $organization, 'project' => $apollo] = summaryOrganization();

    $hermes  = $organization->run(fn() => Project::factory()->create(['name' => 'Hermes']));
    $manager = summaryMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    $alice   = summaryMember($organization, 'Alice Apollo');
    $bob     = summaryMember($organization, 'Bob Hermes');

    attachToProject($organization, $apollo, $manager);
    attachToProject($organization, $apollo, $alice);
    attachToProject($organization, $hermes, $bob);
    summaryWorkWeek($organization, $alice, $apollo);
    summaryWorkWeek($organization, $bob, $hermes);

    summarySend();

    $sent = summariesSentTo($manager);

    expect($sent)->toHaveCount(1)
        ->and(array_keys(summaryRows($sent[0])))->toEqualCanonicalizing(['Pat Manager', 'Alice Apollo'])
        ->and($sent[0]->role)->toBe(DefaultOrganizationRoles::MANAGER);
});

test('managers of different projects each get only their own people', function (): void {
    ['organization' => $organization, 'project' => $apollo] = summaryOrganization();

    $hermes = $organization->run(fn() => Project::factory()->create());
    $pat    = summaryMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    $quinn  = summaryMember($organization, 'Quinn Manager', DefaultOrganizationRoles::MANAGER);
    $alice  = summaryMember($organization, 'Alice Apollo');
    $bob    = summaryMember($organization, 'Bob Hermes');

    attachToProject($organization, $apollo, $pat);
    attachToProject($organization, $apollo, $alice);
    attachToProject($organization, $hermes, $quinn);
    attachToProject($organization, $hermes, $bob);
    summaryWorkWeek($organization, $alice, $apollo);
    summaryWorkWeek($organization, $bob, $hermes);

    summarySend();

    expect(array_keys(summaryRows(summariesSentTo($pat)[0])))->toEqualCanonicalizing(['Pat Manager', 'Alice Apollo'])
        ->and(array_keys(summaryRows(summariesSentTo($quinn)[0])))->toEqualCanonicalizing(['Quinn Manager', 'Bob Hermes']);
});

test('a person on two of the manager\'s projects is listed once', function (): void {
    ['organization' => $organization, 'project' => $apollo] = summaryOrganization();

    $hermes  = $organization->run(fn() => Project::factory()->create());
    $manager = summaryMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    $alice   = summaryMember($organization, 'Alice Both');

    foreach ([$apollo, $hermes] as $project) {
        attachToProject($organization, $project, $manager);
        attachToProject($organization, $project, $alice);
    }

    summaryWorkWeek($organization, $alice, $apollo);

    summarySend();

    expect(array_keys(summaryRows(summariesSentTo($manager)[0])))->toEqualCanonicalizing(['Pat Manager', 'Alice Both']);
});

test('a manager\'s rows count only the hours on their projects, as Reports does', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $apollo] = summaryOrganization();

    $other   = $organization->run(fn() => Project::factory()->create());
    $manager = summaryMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    $alice   = summaryMember($organization, 'Alice Split');

    attachToProject($organization, $apollo, $manager);
    attachToProject($organization, $apollo, $alice);
    attachToProject($organization, $other, $alice);
    summaryWorkWeek($organization, $alice, $apollo, 14400);
    summaryWorkWeek($organization, $alice, $other, 14400);

    summarySend();

    expect(summaryRows(summariesSentTo($manager)[0])['Alice Split'])->toBe([
        'trackedSeconds' => 5 * 14400,
        'targetSeconds'  => 5 * 28800,
        'flags'          => [TeamSummaryFlag::BelowTarget->value],
    ])->and(summaryRows(summariesSentTo($admin)[0])['Alice Split'])->toBe([
        'trackedSeconds' => 5 * 28800,
        'targetSeconds'  => 5 * 28800,
        'flags'          => [],
    ]);
});

test('a manager who belongs to no project gets no email', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $manager = summaryMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    summaryWorkWeek($organization, summaryMember($organization, 'Alice Busy'), $project);

    summarySend();

    expect(summariesSentTo($manager))->toBeEmpty()
        ->and(summariesSentTo($admin))->toHaveCount(1);
});

test('a manager\'s projects never pull in another organization\'s members', function (): void {
    ['organization' => $organization, 'project' => $apollo] = summaryOrganization();

    $manager = summaryMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    $alice   = summaryMember($organization, 'Alice Apollo');
    attachToProject($organization, $apollo, $manager);
    attachToProject($organization, $apollo, $alice);
    summaryWorkWeek($organization, $alice, $apollo);

    $other        = Organization::factory()->inTimezone('UTC')->create();
    $otherProject = $other->run(fn() => Project::factory()->create());
    $outsider     = summaryMember($other, 'Olga Outsider');
    $other->users()->attach($manager, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    attachToProject($other, $otherProject, $manager);
    attachToProject($other, $otherProject, $outsider);

    summarySend();

    expect(summariesSentTo($manager))->toHaveCount(1)
        ->and(array_keys(summaryRows(summariesSentTo($manager)[0])))->not->toContain('Olga Outsider');
});

test('a deactivated member of the manager\'s project is left out of the manager\'s rows', function (): void {
    ['organization' => $organization, 'project' => $apollo] = summaryOrganization();

    $manager = summaryMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    $alice   = summaryMember($organization, 'Alice Apollo');
    $gone    = summaryMember($organization, 'Gone Apollo');

    foreach ([$manager, $alice, $gone] as $member) {
        attachToProject($organization, $apollo, $member);
    }

    summaryWorkWeek($organization, $alice, $apollo);
    summaryWorkWeek($organization, $gone, $apollo);
    $organization->users()->updateExistingPivot($gone->id, ['deactivated_at' => now()]);

    summarySend();

    expect(array_keys(summaryRows(summariesSentTo($manager)[0])))->toEqualCanonicalizing(['Pat Manager', 'Alice Apollo']);
});
