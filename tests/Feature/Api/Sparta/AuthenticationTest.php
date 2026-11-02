<?php

declare(strict_types = 1);

use App\Http\Middleware\AuthenticateSpartaApiKey;
use App\Models\Organization;
use App\Models\SpartaConnection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;

const SPARTA_PROBE_URL = '/api/sparta/_probe';

beforeEach(function () {
    Route::middleware(['api', 'throttle:sparta', AuthenticateSpartaApiKey::class])
        ->get(SPARTA_PROBE_URL, fn() => response()->json([
            'organization_id' => tenant()?->getTenantKey(),
            'connection_id'   => request()->attributes->get('spartaConnection')?->id,
        ]));
});

function spartaConnectionWithKey(Organization $organization, string $key): SpartaConnection
{
    return $organization->run(fn() => SpartaConnection::factory()->withKey($key)->create());
}

/** @return array<string, string> */
function spartaHeaders(string $key): array
{
    return ['Authorization' => "Bearer {$key}"];
}

test('a request without a valid key is unauthenticated', function (?string $header) {
    $organization = Organization::factory()->create();
    spartaConnectionWithKey($organization, 'chr_' . str_repeat('a', 48));

    $this->withHeaders($header === null ? [] : ['Authorization' => $header])
        ->getJson(SPARTA_PROBE_URL)
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);
})->with([
    'missing'   => [null],
    'malformed' => ['Token chr_' . str_repeat('a', 48)],
    'unknown'   => ['Bearer chr_' . str_repeat('b', 48)],
]);

test('a valid key initializes tenancy for its organization', function () {
    $organization = Organization::factory()->create();
    Organization::factory()->create();
    $key        = SpartaConnection::generateKey();
    $connection = spartaConnectionWithKey($organization, $key);

    $this->withHeaders(spartaHeaders($key))
        ->getJson(SPARTA_PROBE_URL)
        ->assertOk()
        ->assertExactJson([
            'organization_id' => $organization->id,
            'connection_id'   => $connection->id,
        ]);
});

test('the key is stored only as a hash', function () {
    $organization = Organization::factory()->create();
    $key          = SpartaConnection::generateKey();
    $connection   = spartaConnectionWithKey($organization, $key);

    expect($key)->toStartWith('chr_')->toHaveLength(52)
        ->and($connection->key_hash)->toBe(hash('sha256', $key))
        ->and($connection->toArray())->not->toHaveKey('key_hash');
});

test('last used is touched at most once a minute', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-03 12:00:00'));

    $organization = Organization::factory()->create();
    $key          = SpartaConnection::generateKey();
    $connection   = spartaConnectionWithKey($organization, $key);

    $this->withHeaders(spartaHeaders($key))->getJson(SPARTA_PROBE_URL)->assertOk();

    $lastUsedAt = fn() => $organization->run(fn() => $connection->fresh()->last_used_at?->toIso8601ZuluString());

    expect($lastUsedAt())->toBe('2026-11-03T12:00:00Z');

    $this->travelTo(CarbonImmutable::parse('2026-11-03 12:00:30'));
    $this->withHeaders(spartaHeaders($key))->getJson(SPARTA_PROBE_URL)->assertOk();

    expect($lastUsedAt())->toBe('2026-11-03T12:00:00Z');

    $this->travelTo(CarbonImmutable::parse('2026-11-03 12:01:30'));
    $this->withHeaders(spartaHeaders($key))->getJson(SPARTA_PROBE_URL)->assertOk();

    expect($lastUsedAt())->toBe('2026-11-03T12:01:30Z');
});

test('a deleted connection no longer authenticates', function () {
    $organization = Organization::factory()->create();
    $key          = SpartaConnection::generateKey();
    $connection   = spartaConnectionWithKey($organization, $key);

    $organization->run(fn() => $connection->delete());

    $this->withHeaders(spartaHeaders($key))->getJson(SPARTA_PROBE_URL)->assertUnauthorized();
});

test('invalid keys are throttled before authentication', function () {
    config(['services.sparta.rate_limit' => 2]);

    $headers = spartaHeaders('chr_' . str_repeat('z', 48));

    $this->withHeaders($headers)->getJson(SPARTA_PROBE_URL)->assertUnauthorized();
    $this->withHeaders($headers)->getJson(SPARTA_PROBE_URL)->assertUnauthorized();
    $this->withHeaders($headers)->getJson(SPARTA_PROBE_URL)->assertTooManyRequests();
});

test('rotating keys from the same ip is still throttled per ip', function () {
    config(['services.sparta.rate_limit' => 2]);

    $this->withHeaders(spartaHeaders('chr_' . str_repeat('x', 48)))->getJson(SPARTA_PROBE_URL)->assertUnauthorized();
    $this->withHeaders(spartaHeaders('chr_' . str_repeat('y', 48)))->getJson(SPARTA_PROBE_URL)->assertUnauthorized();
    $this->withHeaders(spartaHeaders('chr_' . str_repeat('w', 48)))->getJson(SPARTA_PROBE_URL)->assertTooManyRequests();
});

test('a valid key is throttled at the configured limit', function () {
    config(['services.sparta.rate_limit' => 2]);

    $organization = Organization::factory()->create();
    $key          = SpartaConnection::generateKey();
    spartaConnectionWithKey($organization, $key);

    $this->withHeaders(spartaHeaders($key))->getJson(SPARTA_PROBE_URL)->assertOk();
    $this->withHeaders(spartaHeaders($key))->getJson(SPARTA_PROBE_URL)->assertOk();
    $this->withHeaders(spartaHeaders($key))->getJson(SPARTA_PROBE_URL)->assertTooManyRequests();
});
