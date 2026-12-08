<?php

declare(strict_types = 1);

use App\Models\User;

use function Pest\Laravel\actingAs;

test('an owner of one organization cannot change the timezone of another', function (): void {
    $owner      = User::factory()->withOrganization()->create();
    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;

    actingAs($owner)
        ->put(route('organization.timezone.update', ['organization' => $other->slug]), ['timezone' => 'America/Sao_Paulo'])
        ->assertNotFound();

    expect($other->fresh()->timezone)->toBe('UTC');
});
