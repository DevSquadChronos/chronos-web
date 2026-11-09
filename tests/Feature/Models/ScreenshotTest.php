<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Screenshot;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

test('the database rejects a second row with the same client_id (DTT-103)', function (): void {
    $organization = Organization::factory()->create();
    $clientId     = (string) Str::uuid();

    $organization->run(function () use ($clientId): void {
        Screenshot::factory()->withClientId($clientId)->create();

        expect(fn() => Screenshot::factory()->withClientId($clientId)->create())
            ->toThrow(QueryException::class);
    });
});

test('multiple screenshots may all have a null client_id (DTT-103)', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        Screenshot::factory()->count(2)->create();

        expect(Screenshot::query()->whereNull('client_id')->count())->toBe(2);
    });
});
