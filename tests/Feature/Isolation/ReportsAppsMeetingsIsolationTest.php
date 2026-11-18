<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

use Tests\Support\AppsMeetings;

test('the apps and meetings report never mixes two organizations', function (): void {
    ['owner' => $ownerA, 'organization' => $organizationA] = reportsOrganization();

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $devB          = reportsMember($organizationB, 'Bruno Dev');
    $devA          = reportsMember($organizationA, 'Alice Dev');

    userDashboardEntry($organizationB, $devB, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 7200);
    userDashboardEntry($organizationA, $devA, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 3600);

    AppsMeetings::recordMeeting($organizationA, $devA, '2026-10-21 08:10:00', 10);
    AppsMeetings::recordMeeting($organizationB, $devB, '2026-10-21 08:10:00', 30);

    $payload = AppsMeetings::payload($ownerA, ['period' => 'this-month', 'person' => [$devB->id]]);

    expect(array_column($payload['meetings']['rows'], 'name'))->toEqualCanonicalizing(['Olivia Owner', 'Alice Dev'])
        ->and($payload['meetings']['total']['trackedSeconds'])->toBe(3600)
        ->and($payload['meetings']['total']['meetingSeconds'])->toBe(600)
        ->and($payload['peopleCount'])->toBe(2);
});

test('the apps and meetings page and export of another organization return 404', function (): void {
    ['owner' => $ownerA] = reportsOrganization();

    $ownerB = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();
    $slug   = $ownerB->currentOrganization->slug;

    actingAs($ownerA)->get(reportsUrl($ownerB->currentOrganization, ['tab' => 'apps-meetings']))->assertNotFound();
    actingAs($ownerA)->get(route('reports.apps-meetings.export', ['organization' => $slug]))->assertNotFound();
});
