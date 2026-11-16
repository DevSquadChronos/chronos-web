<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Models\TrackingSession;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

/** @return array{owner: User, organization: Organization, project: Project, person: User, session: TrackingSession} */
function lowActivityPerson(string $name = 'Lia Dev'): array
{
    $setup  = reportsOrganization();
    $person = reportsMember($setup['organization'], $name);

    return [...$setup, 'person' => $person, 'session' => reportsSession($setup['organization'], $person, $setup['project'])];
}

/** @return array<int, string> */
function lowActivityFlags(User $viewer, string $name = 'Lia Dev'): array
{
    return reportsOverviewPeople(reportsOverview($viewer, ['period' => 'last-week']))[$name]['flags'];
}

test('a day below the usual level minus 8 points raises low activity', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'session' => $session] = lowActivityPerson();

    reportsSamples($organization, $session, '2026-10-01 10:00:00', mouse: 70);
    reportsSamples($organization, $session, '2026-10-20 10:00:00', mouse: 55);

    expect(lowActivityFlags($owner))->toContain('low-activity');
});

test('a day exactly at the bottom of the normal range is not flagged', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'session' => $session] = lowActivityPerson();

    reportsSamples($organization, $session, '2026-10-01 10:00:00', mouse: 70);
    reportsSamples($organization, $session, '2026-10-20 10:00:00', mouse: 62);

    expect(lowActivityFlags($owner))->not->toContain('low-activity');
});

test('days above the normal range never raise low activity', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'session' => $session] = lowActivityPerson();

    reportsSamples($organization, $session, '2026-10-01 10:00:00', mouse: 70);
    reportsSamples($organization, $session, '2026-10-20 10:00:00', mouse: 95);

    expect(lowActivityFlags($owner))->not->toContain('low-activity');
});

test('without samples in the baseline window there is no low activity flag', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'session' => $session] = lowActivityPerson();

    reportsSamples($organization, $session, '2026-10-20 10:00:00', mouse: 5);

    expect(lowActivityFlags($owner))->not->toContain('low-activity');
});

test('the baseline covers the 56 days before the period and ignores the period itself', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'session' => $session] = lowActivityPerson();

    reportsSamples($organization, $session, '2026-08-24 00:30:00', mouse: 70);
    reportsSamples($organization, $session, '2026-08-23 23:30:00', mouse: 0, keyboard: 0, count: 10);
    reportsSamples($organization, $session, '2026-10-20 10:00:00', mouse: 50, count: 10);

    expect(lowActivityFlags($owner))->toContain('low-activity');
});

test('the baseline only uses projects the viewer may see', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $shared] = reportsOrganization();

    $manager = reportsMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    $manager->update(['current_organization_id' => $organization->id]);
    $alice  = reportsMember($organization, 'Alice Peer');
    $hidden = $organization->run(fn() => Project::factory()->create(['name' => 'Hidden']));

    attachToProject($organization, $shared, $manager);
    attachToProject($organization, $shared, $alice);

    $sharedSession = reportsSession($organization, $alice, $shared);
    reportsSamples($organization, $sharedSession, '2026-10-01 10:00:00', mouse: 70);
    reportsSamples($organization, reportsSession($organization, $alice, $hidden), '2026-10-02 10:00:00', mouse: 0, keyboard: 0, count: 20);
    reportsSamples($organization, $sharedSession, '2026-10-20 10:00:00', mouse: 55);

    expect(lowActivityFlags($manager, 'Alice Peer'))->toContain('low-activity')
        ->and(lowActivityFlags($owner, 'Alice Peer'))->not->toContain('low-activity');
});
