<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\Database\Factories\ClientFactory;
use Laravel\Passport\Token;

test('public clients of assistants that never connected or lost every token are pruned after a day', function (): void {
    $owner = User::factory()->create();

    $this->travelTo(now()->subDays(2));
    $neverConnected = ClientFactory::new()->asPublic()->create();
    $connected      = ClientFactory::new()->asPublic()->create();
    $ownedClient    = ClientFactory::new()->asPublic()->create(['owner_type' => $owner->getMorphClass(), 'owner_id' => $owner->id]);
    $confidential   = ClientFactory::new()->create();
    $this->travelBack();

    $justRegistered = ClientFactory::new()->asPublic()->create();

    Token::query()->forceCreate([
        'id'         => Str::random(80),
        'user_id'    => $owner->id,
        'client_id'  => $connected->getKey(),
        'scopes'     => ['mcp:use'],
        'revoked'    => false,
        'expires_at' => now()->addHour(),
    ]);

    $this->artisan('mcp:prune-oauth-clients')->assertSuccessful();

    expect(Client::query()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$connected, $ownedClient, $confidential, $justRegistered])->map->getKey()->sort()->values()->all())
        ->and(Client::query()->whereKey($neverConnected->getKey())->exists())->toBeFalse();
});
