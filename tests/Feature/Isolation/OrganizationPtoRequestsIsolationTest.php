<?php

declare(strict_types = 1);

use App\Models\User;

use function Pest\Laravel\actingAs;

test('an owner of one organization cannot change pto requests of another', function (): void {
    $owner      = User::factory()->withOrganization()->create();
    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;

    actingAs($owner)
        ->put(route('organization.ptoRequests.update', ['organization' => $other->slug]), ['pto_requests_enabled' => false])
        ->assertNotFound();

    expect($other->fresh()->allowsPtoRequests())->toBeTrue();
});

test('an owner of one organization cannot change the time off allowance of another', function (): void {
    $owner      = User::factory()->withOrganization()->create();
    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;

    actingAs($owner)
        ->put(route('organization.ptoRequests.update', ['organization' => $other->slug]), ['pto_requests_enabled' => true, 'time_off_allowance_hours' => 160])
        ->assertNotFound();

    expect($other->fresh()->time_off_allowance_hours)->toBeNull();
});
