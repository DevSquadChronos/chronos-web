<?php

declare(strict_types = 1);

use App\Models\Organization;
use Illuminate\Support\Facades\ParallelTesting;

test('a slug is generated automatically from the name with a random suffix', function () {
    $organization = Organization::factory()->create(['name' => 'Acme Inc']);

    expect($organization->slug)->toMatch('/^acme-inc-[a-z0-9]{4}$/');
});

test('two organizations with the same name get different slugs', function () {
    $first  = Organization::factory()->create(['name' => 'Acme Inc']);
    $second = Organization::factory()->create(['name' => 'Acme Inc']);

    expect($first->slug)->not->toBe($second->slug);
});

test('the database name is based on the id, not the slug', function () {
    $organization = Organization::factory()->create(['name' => 'Acme Inc']);

    expect($organization->getDatabaseName())->toBe('tenant_' . $organization->id);
});

test('the tenant database name generator uses id, not slug', function () {
    $organization = Organization::factory()->create(['name' => 'Acme Inc']);

    // Under `--parallel`, the generator suffixes the name with the worker's
    // token so concurrent workers can't collide on the same physical
    // database name for the same auto-increment id.
    $expected = 'tenant_' . $organization->id;

    if ($token = ParallelTesting::token()) {
        $expected .= "_{$token}";
    }

    expect($organization->database()->getName())->toBe($expected);
});
