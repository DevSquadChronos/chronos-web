<?php

declare(strict_types = 1);

use App\Models\Organization;

test('a slug is generated automatically from the name with a random suffix', function () {
    $organization = Organization::factory()->create(['name' => 'Acme Inc']);

    expect($organization->slug)->toMatch('/^acme-inc-[a-z0-9]{4}$/');
});

test('two organizations with the same name get different slugs', function () {
    $first  = Organization::factory()->create(['name' => 'Acme Inc']);
    $second = Organization::factory()->create(['name' => 'Acme Inc']);

    expect($first->slug)->not->toBe($second->slug);
});

test('the database name is based on the slug', function () {
    $organization = Organization::factory()->create(['name' => 'Acme Inc']);

    expect($organization->getDatabaseName())->toBe($organization->slug);
});

test('the tenant database name generator uses the slug', function () {
    $organization = Organization::factory()->create(['name' => 'Acme Inc']);

    expect($organization->database()->getName())->toBe($organization->slug);
});
