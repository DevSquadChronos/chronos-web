<?php

declare(strict_types = 1);

use App\Models\PtoRequest;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('a request of another organization cannot be cancelled and is not listed', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();
    $orgA   = $ownerA->currentOrganization;
    $orgB   = $ownerB->currentOrganization;
    $member = activeMemberOf($orgA);

    $own     = $orgA->run(fn() => PtoRequest::factory()->create(['user_id' => $member->id]));
    $foreign = $orgB->run(fn() => PtoRequest::factory()->create(['user_id' => $member->id]));

    actingAs($member)->post(route('timeOff.cancel', ['organization' => $orgA->slug, 'ptoRequest' => $foreign->id]))
        ->assertNotFound();

    actingAs($member)->get(route('timeOff.index', ['organization' => $orgA->slug]))
        ->assertInertia(fn(Assert $page) => $page->has('requests', 1)->where('requests.0.id', $own->id));
});
