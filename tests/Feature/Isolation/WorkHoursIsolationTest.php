<?php

declare(strict_types = 1);

use App\Models\User;

use function Pest\Laravel\actingAs;

test('an owner cannot change expected hours of a member who only belongs to another workspace', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $b      = $ownerB->currentOrganization;
    $member = activeMemberOf($b);

    actingAs($ownerA)
        ->put(route('workHours.members.update', ['organization' => $ownerA->currentOrganization->slug, 'user' => $member->id]), ['expected_weekly_hours' => 10])
        ->assertNotFound();

    actingAs($ownerA)->put(route('workHours.update', ['organization' => $ownerA->currentOrganization->slug]), ['expected_weekly_hours' => 10]);

    expect($b->fresh()->expectedWeeklyHours())->toBe(40.0)
        ->and($b->users()->find($member->id)->pivot->expected_weekly_hours)->toBeNull();
});
