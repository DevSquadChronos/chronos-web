<?php

declare(strict_types = 1);

use App\Models\OrganizationApiKey;
use App\Models\User;

test('the key identifies its organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $this->withToken($key)->getJson(route('api.external.organization.show'))
        ->assertOk()
        ->assertExactJson(['data' => [
            'id'       => $organization->id,
            'slug'     => $organization->slug,
            'name'     => $organization->name,
            'timezone' => 'UTC',
        ]]);
});

test('each key sees only its own organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;
    $otherKey   = OrganizationApiKey::generateKey();

    $other->run(fn() => OrganizationApiKey::factory()->withKey($otherKey)->create(['connected_by_user_id' => $otherOwner->id]));

    $this->withToken($key)->getJson(route('api.external.organization.show'))->assertJsonPath('data.id', $organization->id);
    $this->withToken($otherKey)->getJson(route('api.external.organization.show'))->assertJsonPath('data.id', $other->id);
});

test('a bad, missing or rotated key is unauthorized', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $this->withToken('chr_' . str_repeat('x', 48))->getJson(route('api.external.organization.show'))->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);
    $this->getJson(route('api.external.organization.show'))->assertUnauthorized();

    $organization->run(fn() => OrganizationApiKey::query()->update(['key_hash' => OrganizationApiKey::hashKey('chr_new')]));

    $this->withToken($key)->getJson(route('api.external.organization.show'))->assertUnauthorized();
});
