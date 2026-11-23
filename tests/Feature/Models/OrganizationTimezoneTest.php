<?php

declare(strict_types = 1);

use App\Models\Organization;
use Illuminate\Support\Facades\DB;

test('a new organization defaults to UTC', function (): void {
    $organization = Organization::factory()->create();

    expect($organization->fresh()->timezone)->toBe('UTC');
});

test('the inTimezone factory state sets the timezone', function (): void {
    $organization = Organization::factory()->inTimezone('Asia/Tokyo')->create();

    expect($organization->fresh()->timezone)->toBe('Asia/Tokyo');
});

test('the timezone is stored in its own column, not the data json', function (): void {
    $organization = Organization::factory()->inTimezone('Asia/Tokyo')->create();

    expect(DB::table('organizations')->where('id', $organization->id)->value('timezone'))->toBe('Asia/Tokyo')
        ->and($organization->fresh()->data)->not->toHaveKey('timezone');
});

test('resolvedTimezone returns the stored valid zone', function (): void {
    $organization = Organization::factory()->inTimezone('America/Sao_Paulo')->create();

    expect($organization->resolvedTimezone())->toBe('America/Sao_Paulo');
});

test('resolvedTimezone falls back to UTC when the stored value is invalid', function (): void {
    $organization = Organization::factory()->create();
    DB::table('organizations')->where('id', $organization->id)->update(['timezone' => 'Not/AZone']);

    expect($organization->fresh()->resolvedTimezone())->toBe('UTC');
});

test('currentTimezone returns the timezone of the initialized tenant', function (): void {
    $organization = Organization::factory()->inTimezone('Asia/Tokyo')->create();

    tenancy()->initialize($organization);

    expect(Organization::currentTimezone())->toBe('Asia/Tokyo');

    tenancy()->end();
});

test('currentTimezone is UTC outside tenant context', function (): void {
    tenancy()->end();

    expect(Organization::currentTimezone())->toBe('UTC');
});
