<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

test('the list returns the organizations the member actively belongs to', function (): void {
    $user = User::factory()->create();

    $atlas = Organization::factory()->create(['name' => 'Atlas Labs']);
    $atlas->users()->attach($user, ['role_id' => $atlas->roleIdFor(DefaultOrganizationRoles::OWNER)]);

    $borealis = Organization::factory()->create(['name' => 'Borealis']);
    $borealis->users()->attach($user, ['role_id' => $borealis->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $response = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/organizations');

    $response->assertOk();
    $response->assertJsonCount(2, 'organizations');
    $response->assertJsonPath('organizations.0.id', $atlas->id);
    $response->assertJsonPath('organizations.0.slug', $atlas->slug);
    $response->assertJsonPath('organizations.0.name', 'Atlas Labs');
    $response->assertJsonPath('organizations.0.role', DefaultOrganizationRoles::OWNER);
    $response->assertJsonPath('organizations.1.role', DefaultOrganizationRoles::MEMBER);
});

test('each organization carries its timezone, falling back to utc when the stored one is invalid', function (): void {
    $user = User::factory()->create();

    $atlas = Organization::factory()->create(['name' => 'Atlas Labs']);
    $atlas->forceFill(['timezone' => 'America/Sao_Paulo'])->save();
    $atlas->users()->attach($user, ['role_id' => $atlas->roleIdFor(DefaultOrganizationRoles::OWNER)]);

    $borealis = Organization::factory()->create(['name' => 'Borealis']);
    $borealis->forceFill(['timezone' => 'Mars/Olympus_Mons'])->save();
    $borealis->users()->attach($user, ['role_id' => $borealis->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $response = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/organizations');

    $response->assertOk();
    $response->assertJsonPath('organizations.0.timezone', 'America/Sao_Paulo');
    $response->assertJsonPath('organizations.1.timezone', 'UTC');
});

test('a deactivated membership is excluded from the list', function (): void {
    $user = User::factory()->create();

    $active = Organization::factory()->create(['name' => 'Atlas Labs']);
    $active->users()->attach($user, ['role_id' => $active->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $deactivated = Organization::factory()->create(['name' => 'Borealis']);
    $deactivated->users()->attach($user, [
        'role_id'        => $deactivated->roleIdFor(DefaultOrganizationRoles::MEMBER),
        'deactivated_at' => now(),
    ]);

    $response = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/organizations');

    $response->assertOk();
    $response->assertJsonCount(1, 'organizations');
    $response->assertJsonPath('organizations.0.slug', $active->slug);
});

test('only the current organization is flagged as current', function (): void {
    $user = User::factory()->create();

    $atlas = Organization::factory()->create(['name' => 'Atlas Labs']);
    $atlas->users()->attach($user, ['role_id' => $atlas->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $borealis = Organization::factory()->create(['name' => 'Borealis']);
    $borealis->users()->attach($user, ['role_id' => $borealis->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $user->update(['current_organization_id' => $borealis->id]);

    $response = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/organizations');

    $response->assertOk();
    $response->assertJsonPath('organizations.0.is_current', false);
    $response->assertJsonPath('organizations.1.is_current', true);
});

test('a member of no organizations receives an empty list', function (): void {
    $user = User::factory()->create();

    $response = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/organizations');

    $response->assertOk();
    $response->assertExactJson(['organizations' => []]);
});

test('an unauthenticated request is refused', function (): void {
    $response = $this->getJson('/api/organizations');

    $response->assertStatus(401);
});

test('the list is ordered by organization name', function (): void {
    $user = User::factory()->create();

    foreach (['Zephyr Systems', 'Atlas Labs', 'Meridian'] as $name) {
        $organization = Organization::factory()->create(['name' => $name]);
        $organization->users()->attach($user, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    }

    $response = $this->withHeaders(tokenHeaderFor($user))->getJson('/api/organizations');

    $response->assertOk();
    expect($response->json('organizations.*.name'))
        ->toBe(['Atlas Labs', 'Meridian', 'Zephyr Systems']);
});
