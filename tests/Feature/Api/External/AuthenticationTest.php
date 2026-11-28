<?php

declare(strict_types = 1);

use App\Http\Middleware\AuthenticateExternalApiKey;
use App\Models\Organization;
use App\Models\OrganizationApiKey;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;

const EXTERNAL_API_PROBE_URL = '/api/external/_probe';

beforeEach(function (): void {
    Route::middleware(['api', 'throttle:external-api', AuthenticateExternalApiKey::class])
        ->get(EXTERNAL_API_PROBE_URL, fn() => response()->json([
            'organization_id' => tenant()?->getTenantKey(),
            'connection_id'   => request()->attributes->get('organizationApiKey')?->id,
        ]));
});

function organizationApiKeyWithKey(Organization $organization, string $key): OrganizationApiKey
{
    return $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create());
}

/** @return array<string, string> */
function externalApiHeaders(string $key): array
{
    return ['Authorization' => "Bearer {$key}"];
}

test('every external api route lives under the consumer-agnostic prefix', function (): void {
    $uris = collect(Route::getRoutes()->getRoutes())
        ->filter(fn(Illuminate\Routing\Route $route) => str_starts_with((string) $route->getName(), 'api.external.'))
        ->map(fn(Illuminate\Routing\Route $route) => $route->uri())
        ->sort()
        ->values()
        ->all();

    expect($uris)->toBe([
        'api/external/activity/edit-time',
        'api/external/activity/pto',
        'api/external/activity/worklog',
        'api/external/organization',
        'api/external/projects',
        'api/external/projects',
        'api/external/projects/{projectId}/members',
        'api/external/projects/{projectId}/members',
        'api/external/projects/{projectId}/members/{userId}',
        'api/external/stats/total',
        'api/external/tasks',
        'api/external/time-entries',
        'api/external/users',
    ]);
});

test('a request without a valid key is unauthenticated', function (?string $header): void {
    $organization = Organization::factory()->create();
    organizationApiKeyWithKey($organization, 'chr_' . str_repeat('a', 48));

    $this->withHeaders($header === null ? [] : ['Authorization' => $header])
        ->getJson(EXTERNAL_API_PROBE_URL)
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);
})->with([
    'missing'   => [null],
    'malformed' => ['Token chr_' . str_repeat('a', 48)],
    'unknown'   => ['Bearer chr_' . str_repeat('b', 48)],
]);

test('a valid key initializes tenancy for its organization', function (): void {
    $organization = Organization::factory()->create();
    Organization::factory()->create();
    $key        = OrganizationApiKey::generateKey();
    $connection = organizationApiKeyWithKey($organization, $key);

    $this->withHeaders(externalApiHeaders($key))
        ->getJson(EXTERNAL_API_PROBE_URL)
        ->assertOk()
        ->assertExactJson([
            'organization_id' => $organization->id,
            'connection_id'   => $connection->id,
        ]);
});

test('the key is stored only as a hash', function (): void {
    $organization = Organization::factory()->create();
    $key          = OrganizationApiKey::generateKey();
    $connection   = organizationApiKeyWithKey($organization, $key);

    expect($key)->toStartWith('chr_')->toHaveLength(52)
        ->and($connection->key_hash)->toBe(hash('sha256', $key))
        ->and($connection->toArray())->not->toHaveKey('key_hash');
});

test('last used is touched at most once a minute', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-03 12:00:00'));

    $organization = Organization::factory()->create();
    $key          = OrganizationApiKey::generateKey();
    $connection   = organizationApiKeyWithKey($organization, $key);

    $this->withHeaders(externalApiHeaders($key))->getJson(EXTERNAL_API_PROBE_URL)->assertOk();

    $lastUsedAt = fn() => $organization->run(fn() => $connection->fresh()->last_used_at?->toIso8601ZuluString());

    expect($lastUsedAt())->toBe('2026-11-03T12:00:00Z');

    $this->travelTo(CarbonImmutable::parse('2026-11-03 12:00:30'));
    $this->withHeaders(externalApiHeaders($key))->getJson(EXTERNAL_API_PROBE_URL)->assertOk();

    expect($lastUsedAt())->toBe('2026-11-03T12:00:00Z');

    $this->travelTo(CarbonImmutable::parse('2026-11-03 12:01:30'));
    $this->withHeaders(externalApiHeaders($key))->getJson(EXTERNAL_API_PROBE_URL)->assertOk();

    expect($lastUsedAt())->toBe('2026-11-03T12:01:30Z');
});

test('a deleted connection no longer authenticates', function (): void {
    $organization = Organization::factory()->create();
    $key          = OrganizationApiKey::generateKey();
    $connection   = organizationApiKeyWithKey($organization, $key);

    $organization->run(fn() => $connection->delete());

    $this->withHeaders(externalApiHeaders($key))->getJson(EXTERNAL_API_PROBE_URL)->assertUnauthorized();
});

test('invalid keys are throttled before authentication', function (): void {
    config(['services.external_api.rate_limit' => 2]);

    $headers = externalApiHeaders('chr_' . str_repeat('z', 48));

    $this->withHeaders($headers)->getJson(EXTERNAL_API_PROBE_URL)->assertUnauthorized();
    $this->withHeaders($headers)->getJson(EXTERNAL_API_PROBE_URL)->assertUnauthorized();
    $this->withHeaders($headers)->getJson(EXTERNAL_API_PROBE_URL)->assertTooManyRequests();
});

test('rotating keys from the same ip is still throttled per ip', function (): void {
    config(['services.external_api.rate_limit' => 2]);

    $this->withHeaders(externalApiHeaders('chr_' . str_repeat('x', 48)))->getJson(EXTERNAL_API_PROBE_URL)->assertUnauthorized();
    $this->withHeaders(externalApiHeaders('chr_' . str_repeat('y', 48)))->getJson(EXTERNAL_API_PROBE_URL)->assertUnauthorized();
    $this->withHeaders(externalApiHeaders('chr_' . str_repeat('w', 48)))->getJson(EXTERNAL_API_PROBE_URL)->assertTooManyRequests();
});

test('a valid key is throttled at the configured limit', function (): void {
    config(['services.external_api.rate_limit' => 2]);

    $organization = Organization::factory()->create();
    $key          = OrganizationApiKey::generateKey();
    organizationApiKeyWithKey($organization, $key);

    $this->withHeaders(externalApiHeaders($key))->getJson(EXTERNAL_API_PROBE_URL)->assertOk();
    $this->withHeaders(externalApiHeaders($key))->getJson(EXTERNAL_API_PROBE_URL)->assertOk();
    $this->withHeaders(externalApiHeaders($key))->getJson(EXTERNAL_API_PROBE_URL)->assertTooManyRequests();
});
