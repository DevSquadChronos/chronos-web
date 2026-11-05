<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

use Tests\Support\ActivityBaselineReport;

test('the activity baseline never shows another organization\'s people or activity', function () {
    ['owner' => $ownerA, 'organization' => $organizationA] = reportsOrganization();
    $ana                                                   = reportsMember($organizationA, 'Ana');
    trackBaseline(baselineSession($organizationA, $ana), '2026-10-19', 70);

    $ownerB        = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['name' => 'Bella Boss']);
    $organizationB = $ownerB->currentOrganization;
    $bruno         = reportsMember($organizationB, 'Bruno B');
    $sessionB      = baselineSession($organizationB, $bruno);
    trackBaseline($sessionB, '2026-10-19', 20);
    trackActivity($sessionB, '2026-10-19 09:00', 60, 90);

    $rows = ActivityBaselineReport::rows($ownerA, [...ActivityBaselineReport::MONDAY, 'person' => [$bruno->id]]);

    expect(array_column($rows, 'name'))->not->toContain('Bruno B')
        ->and(array_column($rows, 'userId'))->not->toContain($bruno->id)
        ->and(ActivityBaselineReport::rowOf($rows, $ana)['usual'])->toBe(70);
});

test('a user of one organization cannot open another organization\'s activity baseline', function () {
    ['owner' => $ownerA] = reportsOrganization();
    $ownerB              = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();

    actingAs($ownerA)->get(ActivityBaselineReport::url($ownerB->currentOrganization))->assertNotFound();
});
