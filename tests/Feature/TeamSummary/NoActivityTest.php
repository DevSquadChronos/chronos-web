<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Notification;

beforeEach(fn() => Notification::fake());

test('no email goes out when nobody in the organization tracked time last week', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');
    summaryTrack($organization, $pia, $project, '2026-11-23 06:00:00', 3600);
    summaryTrack($organization, $pia, $project, '2026-11-15 10:00:00', 3600);

    summarySend();

    Notification::assertNothingSent();
});

test('a manager whose projects have no other members gets no email when nobody tracked', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $manager = summaryMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    attachToProject($organization, $project, $manager);

    summarySend();

    expect(summariesSentTo($manager))->toBeEmpty();
});

test('a manager whose people tracked nothing is skipped while the admin still gets the organization\'s summary', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $apollo] = summaryOrganization();

    $hermes  = $organization->run(fn() => Project::factory()->create());
    $manager = summaryMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);
    $quiet   = summaryMember($organization, 'Quinn Quiet');
    $busy    = summaryMember($organization, 'Bea Busy');

    attachToProject($organization, $apollo, $manager);
    attachToProject($organization, $apollo, $quiet);
    attachToProject($organization, $hermes, $busy);
    summaryWorkWeek($organization, $busy, $hermes);

    summarySend();

    expect(summariesSentTo($manager))->toBeEmpty()
        ->and(summariesSentTo($admin))->toHaveCount(1);
});

test('a skipped week can still be sent later if time is added before the next run', function (): void {
    ['admin' => $admin, 'organization' => $organization, 'project' => $project] = summaryOrganization();

    $pia = summaryMember($organization, 'Pia Dev');

    summarySend();
    summaryTrack($organization, $pia, $project, '2026-11-18 09:00:00', 3600);
    test()->travel(15)->minutes();
    summarySend();

    expect(summariesSentTo($admin))->toHaveCount(1);
});
