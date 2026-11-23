<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

function runTimezoneBackfill(): void
{
    (require database_path('migrations/2026_11_19_120951_add_timezone_to_organizations_table.php'))->backfill();
}

function organizationOwnedBy(?string $ownerTimezone): Organization
{
    $owner = User::factory()->withOrganization()->create();
    DB::table('users')->where('id', $owner->id)->update(['timezone' => $ownerTimezone]);

    return $owner->currentOrganization;
}

test('backfill copies the owner timezone when it is a valid zone', function (): void {
    $organization = organizationOwnedBy('Asia/Tokyo');

    runTimezoneBackfill();

    expect($organization->fresh()->timezone)->toBe('Asia/Tokyo');
});

test('backfill keeps UTC when the owner has no timezone', function (): void {
    $organization = organizationOwnedBy(null);

    runTimezoneBackfill();

    expect($organization->fresh()->timezone)->toBe('UTC');
});

test('backfill keeps UTC when the owner timezone is not a valid zone', function (): void {
    $organization = organizationOwnedBy('Not/AZone');

    runTimezoneBackfill();

    expect($organization->fresh()->timezone)->toBe('UTC');
});

test('backfill ignores the timezone of non-owner members', function (): void {
    $organization = organizationOwnedBy(null);
    $admin        = User::factory()->create(['timezone' => 'Europe/Paris']);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    runTimezoneBackfill();

    expect($organization->fresh()->timezone)->toBe('UTC');
});

test('backfill is idempotent', function (): void {
    $organization = organizationOwnedBy('America/Sao_Paulo');

    runTimezoneBackfill();
    runTimezoneBackfill();

    expect($organization->fresh()->timezone)->toBe('America/Sao_Paulo');
});
