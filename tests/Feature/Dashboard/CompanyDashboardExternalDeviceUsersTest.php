<?php

declare(strict_types = 1);

use App\Models\UsbDeviceEvent;
use App\Models\User;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-20 12:00:00', 'UTC'));
});

function externalDeviceUsersUrl(string $slug, array $query = []): string
{
    return route('dashboard.company.external-devices.users', ['organization' => $slug, ...$query]);
}

test('lists the users who connected an external device with a connection count', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $member->update(['name' => 'Device User']);
    $clean = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        UsbDeviceEvent::factory()->count(2)->by($member)->create(['occurred_at' => '2026-11-18 10:00:00']);
    });

    $response = actingAs($owner)->getJson(externalDeviceUsersUrl($organization->slug, ['period' => 'month']));

    $response->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $member->id)
        ->assertJsonPath('users.0.name', 'Device User')
        ->assertJsonPath('users.0.value', '2 connections');

    expect($clean->id)->not->toBe($member->id);
});

test('returns an empty list when no external device was connected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    activeMemberOf($organization);

    actingAs($owner)
        ->getJson(externalDeviceUsersUrl($organization->slug, ['period' => 'month']))
        ->assertOk()
        ->assertJsonCount(0, 'users');
});

test('denies a member without company insights', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    actingAs($member)
        ->getJson(externalDeviceUsersUrl($organization->slug, ['period' => 'month']))
        ->assertRedirect();
});

test('breaks equal connection-count ties by name', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $zoe          = activeMemberOf($organization);
    $zoe->update(['name' => 'Zoe Zephyr']);
    $amy = activeMemberOf($organization);
    $amy->update(['name' => 'Amy Adams']);

    // Both connected the same number of devices, so the name decides the order.
    $organization->run(function () use ($zoe, $amy): void {
        UsbDeviceEvent::factory()->count(2)->by($zoe)->create(['occurred_at' => '2026-11-18 10:00:00']);
        UsbDeviceEvent::factory()->count(2)->by($amy)->create(['occurred_at' => '2026-11-18 10:00:00']);
    });

    $response = actingAs($owner)->getJson(externalDeviceUsersUrl($organization->slug, ['period' => 'month']));

    $response->assertOk()->assertJsonCount(2, 'users');
    expect($response->json('users.*.name'))->toBe(['Amy Adams', 'Zoe Zephyr']);
});
