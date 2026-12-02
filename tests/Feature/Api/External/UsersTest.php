<?php

declare(strict_types = 1);

use App\Actions\ExternalApi\RegenerateApiKey;
use App\Models\Organization;
use App\Models\OrganizationApiKey;
use Carbon\CarbonImmutable;

/** @return array<string, string> */
function externalApiUsersHeaders(Organization $organization): array
{
    $key = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create());

    return ['Authorization' => "Bearer {$key}"];
}

test('the external api lists every member of the organization, deactivated included', function (): void {
    $organization = Organization::factory()->inTimezone('America/Sao_Paulo')->create();
    $ana          = activeMemberOf($organization);
    $bruno        = activeMemberOf($organization);

    $ana->update(['name' => 'Ana Souza', 'email' => 'ana.souza@devsquad.com', 'timezone' => 'America/Sao_Paulo']);
    $bruno->update(['name' => 'Bruno Lima', 'email' => 'bruno.lima@devsquad.com', 'timezone' => null]);

    $organization->users()->updateExistingPivot($bruno->id, ['deactivated_at' => CarbonImmutable::parse('2026-10-15 13:02:11')]);

    $this->withHeaders(externalApiUsersHeaders($organization))
        ->getJson(route('api.external.users.index'))
        ->assertOk()
        ->assertExactJson([
            'data' => [
                [
                    'id'             => $ana->id,
                    'name'           => 'Ana Souza',
                    'email'          => 'ana.souza@devsquad.com',
                    'timezone'       => 'America/Sao_Paulo',
                    'deactivated_at' => null,
                    'active'         => true,
                    'deleted_at'     => null,
                ],
                [
                    'id'             => $bruno->id,
                    'name'           => 'Bruno Lima',
                    'email'          => 'bruno.lima@devsquad.com',
                    'timezone'       => 'America/Sao_Paulo',
                    'deactivated_at' => '2026-10-15T13:02:11.000Z',
                    'active'         => false,
                    'deleted_at'     => null,
                ],
            ],
        ]);
});

test('a UTC organization reports UTC whatever the member timezone is', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $member->update(['timezone' => 'Asia/Tokyo']);

    $this->withHeaders(externalApiUsersHeaders($organization))
        ->getJson(route('api.external.users.index'))
        ->assertOk()
        ->assertJsonPath('data.0.timezone', 'UTC');
});

test('members of other organizations are left out', function (): void {
    $organization = Organization::factory()->create();
    $other        = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $outsider     = activeMemberOf($other);

    $this->withHeaders(externalApiUsersHeaders($organization))
        ->getJson(route('api.external.users.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $member->id)
        ->assertJsonMissing(['id' => $outsider->id]);
});

test('members are ordered by id', function (): void {
    $organization = Organization::factory()->create();
    $members      = collect(range(1, 3))->map(fn() => activeMemberOf($organization));

    $ids = $this->withHeaders(externalApiUsersHeaders($organization))
        ->getJson(route('api.external.users.index'))
        ->json('data.*.id');

    expect($ids)->toBe($members->pluck('id')->sort()->values()->all());
});

test('a regenerated key locks the old one out', function (): void {
    $organization = Organization::factory()->create();
    $owner        = activeMemberOf($organization);
    $oldKey       = OrganizationApiKey::generateKey();

    $connection = $organization->run(fn() => OrganizationApiKey::factory()->withKey($oldKey)->create(['connected_by_user_id' => $owner->id]));
    $newKey     = $organization->run(fn() => app(RegenerateApiKey::class)->handle($connection, $owner));

    $this->withHeaders(['Authorization' => "Bearer {$oldKey}"])->getJson(route('api.external.users.index'))->assertUnauthorized();
    $this->withHeaders(['Authorization' => "Bearer {$newKey}"])->getJson(route('api.external.users.index'))->assertOk();
});
