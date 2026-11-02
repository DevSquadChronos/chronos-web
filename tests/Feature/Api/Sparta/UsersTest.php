<?php

declare(strict_types = 1);

use App\Actions\Sparta\RegenerateSpartaKey;
use App\Models\Organization;
use App\Models\SpartaConnection;
use Carbon\CarbonImmutable;

/** @return array<string, string> */
function spartaUsersHeaders(Organization $organization): array
{
    $key = SpartaConnection::generateKey();

    $organization->run(fn() => SpartaConnection::factory()->withKey($key)->create());

    return ['Authorization' => "Bearer {$key}"];
}

test('sparta lists every member of the organization, deactivated included', function () {
    $organization = Organization::factory()->create();
    $ana          = activeMemberOf($organization);
    $bruno        = activeMemberOf($organization);

    $ana->update(['name' => 'Ana Souza', 'email' => 'ana.souza@devsquad.com', 'timezone' => 'America/Sao_Paulo']);
    $bruno->update(['name' => 'Bruno Lima', 'email' => 'bruno.lima@devsquad.com', 'timezone' => null]);

    $organization->users()->updateExistingPivot($bruno->id, ['deactivated_at' => CarbonImmutable::parse('2026-10-15 13:02:11')]);

    $this->withHeaders(spartaUsersHeaders($organization))
        ->getJson(route('api.sparta.users.index'))
        ->assertOk()
        ->assertExactJson([
            'data' => [
                [
                    'id'             => $ana->id,
                    'name'           => 'Ana Souza',
                    'email'          => 'ana.souza@devsquad.com',
                    'timezone'       => 'America/Sao_Paulo',
                    'deactivated_at' => null,
                ],
                [
                    'id'             => $bruno->id,
                    'name'           => 'Bruno Lima',
                    'email'          => 'bruno.lima@devsquad.com',
                    'timezone'       => 'UTC',
                    'deactivated_at' => '2026-10-15T13:02:11.000Z',
                ],
            ],
        ]);
});

test('members of other organizations are left out', function () {
    $organization = Organization::factory()->create();
    $other        = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $outsider     = activeMemberOf($other);

    $this->withHeaders(spartaUsersHeaders($organization))
        ->getJson(route('api.sparta.users.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $member->id)
        ->assertJsonMissing(['id' => $outsider->id]);
});

test('members are ordered by id', function () {
    $organization = Organization::factory()->create();
    $members      = collect(range(1, 3))->map(fn() => activeMemberOf($organization));

    $ids = $this->withHeaders(spartaUsersHeaders($organization))
        ->getJson(route('api.sparta.users.index'))
        ->json('data.*.id');

    expect($ids)->toBe($members->pluck('id')->sort()->values()->all());
});

test('a regenerated key locks the old one out', function () {
    $organization = Organization::factory()->create();
    $owner        = activeMemberOf($organization);
    $oldKey       = SpartaConnection::generateKey();

    $connection = $organization->run(fn() => SpartaConnection::factory()->withKey($oldKey)->create(['connected_by_user_id' => $owner->id]));
    $newKey     = $organization->run(fn() => app(RegenerateSpartaKey::class)->handle($connection, $owner));

    $this->withHeaders(['Authorization' => "Bearer {$oldKey}"])->getJson(route('api.sparta.users.index'))->assertUnauthorized();
    $this->withHeaders(['Authorization' => "Bearer {$newKey}"])->getJson(route('api.sparta.users.index'))->assertOk();
});
