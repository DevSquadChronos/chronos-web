<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('a time window on another organization\'s member is refused with a not found response', function (): void {
    $ownerA = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();
    $ownerB = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create();
    $bruno  = reportsMember($ownerB->currentOrganization, 'Bruno B');

    $window = ['member' => $bruno->id, 'view' => 'day', 'date' => '2026-10-19', 'from' => '13:10', 'to' => '14:40'];

    actingAs($ownerA)->get(screencastsUrl($ownerA->currentOrganization, $window))->assertNotFound();
    actingAs($ownerA)->get(screencastsUrl($ownerB->currentOrganization, $window))->assertNotFound();
});
