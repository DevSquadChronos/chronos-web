<?php

declare(strict_types = 1);

use App\Models\Organization;

test('a slug is generated automatically from the name', function () {
    $organization = Organization::factory()->create(['name' => 'Acme Inc']);

    expect($organization->slug)->toBe('acme-inc');
});

test('a colliding slug gets a numeric suffix', function () {
    Organization::factory()->create(['name' => 'Acme Inc']);
    $second = Organization::factory()->create(['name' => 'Acme Inc']);

    expect($second->slug)->toBe('acme-inc-2');
});

test('the database name is based on the id, not the slug', function () {
    $organization = Organization::factory()->create(['name' => 'Acme Inc']);

    expect($organization->getDatabaseName())->toBe('tenant_' . $organization->id);
});

test('the tenant database name generator uses id, not slug', function () {
    $organization = Organization::factory()->create(['name' => 'Acme Inc']);

    expect($organization->database()->getName())->toBe('tenant_' . $organization->id);
});
