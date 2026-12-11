<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;

use function Pest\Laravel\actingAs;

test('a slug is generated automatically from the name with a random suffix', function (): void {
    $organization = Organization::factory()->create(['name' => 'Acme Inc']);

    expect($organization->slug)->toMatch('/^acme-inc-[a-z0-9]{4}$/');
});

test('two organizations with the same name get different slugs', function (): void {
    $first  = Organization::factory()->create(['name' => 'Acme Inc']);
    $second = Organization::factory()->create(['name' => 'Acme Inc']);

    expect($first->slug)->not->toBe($second->slug);
});

test('the tenant key is the numeric id, while the slug stays the url identifier', function (): void {
    $organization = Organization::factory()->create(['name' => 'Acme Inc']);

    expect($organization->getTenantKeyName())->toBe('id')
        ->and($organization->getTenantKey())->toBe($organization->id);
});

test('an organization is identified by the slug in the path', function (): void {
    $owner        = User::factory()->withOrganization('Acme Inc')->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertOk();

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => (string) $organization->id]))
        ->assertNotFound();
});
