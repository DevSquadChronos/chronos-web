<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\OrganizationApiKey;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

function externalApiRoute(string $action, Organization $organization): string
{
    return route("integrations.external-api.{$action}", ['organization' => $organization->slug]);
}

function flashedExternalApiKey(): string
{
    $key = session()->get(SessionKey::FLASH_DATA, [])['externalApiKey'] ?? null;

    expect($key)->toBeString()->toMatch('/^chr_[A-Za-z0-9]{48}$/');

    return $key;
}

function organizationApiKeyOf(Organization $organization): ?OrganizationApiKey
{
    return $organization->run(fn() => OrganizationApiKey::query()->first());
}

test('the owner generates the api key and gets it once', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->from(route('integrations.index', ['organization' => $organization->slug]))
        ->post(externalApiRoute('store', $organization))
        ->assertRedirect(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'API key generated']);

    $key        = flashedExternalApiKey();
    $connection = organizationApiKeyOf($organization);

    expect($connection->key_hash)->toBe(hash('sha256', $key))
        ->and($connection->connected_by_user_id)->toBe($owner->id);
});

test('connecting twice keeps the existing connection', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $existing     = $organization->run(fn() => OrganizationApiKey::factory()->create(['connected_by_user_id' => $owner->id]));

    actingAs($owner)
        ->post(externalApiRoute('store', $organization))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'An API key already exists.'])
        ->assertInertiaFlashMissing('externalApiKey');

    expect($organization->run(fn() => OrganizationApiKey::query()->count()))->toBe(1)
        ->and(organizationApiKeyOf($organization)->key_hash)->toBe($existing->key_hash);
});

test('an admin regenerates the key and the old one stops matching', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $oldKey       = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($oldKey)->create(['connected_by_user_id' => $owner->id]));

    actingAs($admin)
        ->put(externalApiRoute('update', $organization))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'API key regenerated']);

    $newKey     = flashedExternalApiKey();
    $connection = organizationApiKeyOf($organization);

    expect($newKey)->not->toBe($oldKey)
        ->and($connection->key_hash)->toBe(hash('sha256', $newKey))
        ->and($connection->key_hash)->not->toBe(hash('sha256', $oldKey))
        ->and($connection->connected_by_user_id)->toBe($admin->id);
});

test('the owner invalidates the api key', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => OrganizationApiKey::factory()->create(['connected_by_user_id' => $owner->id]));

    actingAs($owner)
        ->delete(externalApiRoute('destroy', $organization))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'API key invalidated']);

    expect(organizationApiKeyOf($organization))->toBeNull();
});

test('regenerating or disconnecting without a connection is not found', function (string $method, string $action): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)->{$method}(externalApiRoute($action, $organization))->assertNotFound();
})->with([
    'regenerate' => ['put', 'update'],
    'disconnect' => ['delete', 'destroy'],
]);

test('managers and members are forbidden', function (string $role, string $method, string $action): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    if ($action !== 'store') {
        $organization->run(fn() => OrganizationApiKey::factory()->create(['connected_by_user_id' => $owner->id]));
    }

    $before = organizationApiKeyOf($organization)?->key_hash;

    actingAs(activeMemberOf($organization, $role))
        ->{$method}(externalApiRoute($action, $organization))
        ->assertForbidden();

    expect(organizationApiKeyOf($organization)?->key_hash)->toBe($before);
})->with([
    'manager' => DefaultOrganizationRoles::MANAGER,
    'member'  => DefaultOrganizationRoles::MEMBER,
])->with([
    'connect'    => ['post', 'store'],
    'regenerate' => ['put', 'update'],
    'disconnect' => ['delete', 'destroy'],
]);

test('the catalog shows the api key as not generated', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('integrations.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('externalApi', null));
});

test('the catalog shows who generated the api key and when it was last used, never the key', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-03 12:00:00'));

    $owner        = User::factory()->withOrganization()->create(['name' => 'Tracy Nice']);
    $organization = $owner->currentOrganization;

    $organization->run(fn() => OrganizationApiKey::factory()->usedRecently()->create(['connected_by_user_id' => $owner->id]));

    actingAs($owner)
        ->get(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('externalApi', [
            'connectedAt' => '2026-11-03T12:00:00.000Z',
            'connectedBy' => 'Tracy Nice',
            'lastUsedAt'  => '2026-11-03T12:00:00.000Z',
        ]));
});

test('the generated key reaches the page as flash data after the redirect', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $index        = route('integrations.index', ['organization' => $organization->slug]);

    $page = actingAs($owner)
        ->from($index)
        ->followingRedirects()
        ->post(externalApiRoute('store', $organization))
        ->assertOk()
        ->viewData('page');

    expect($page['component'])->toBe('organization-settings/integrations')
        ->and($page['flash']['externalApiKey'] ?? null)->toMatch('/^chr_[A-Za-z0-9]{48}$/')
        ->and($page['props'])->not->toHaveKey('externalApiKey');
});

test('an impersonation session cannot generate or regenerate the api key', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->withSession(['impersonate' => $owner->id])
        ->post(externalApiRoute('store', $organization))
        ->assertForbidden();

    expect(organizationApiKeyOf($organization))->toBeNull();

    $existing = $organization->run(fn() => OrganizationApiKey::factory()->create(['connected_by_user_id' => $owner->id]));

    actingAs($owner)
        ->withSession(['impersonate' => $owner->id])
        ->put(externalApiRoute('update', $organization))
        ->assertForbidden();

    expect(organizationApiKeyOf($organization)->key_hash)->toBe($existing->key_hash);
});
