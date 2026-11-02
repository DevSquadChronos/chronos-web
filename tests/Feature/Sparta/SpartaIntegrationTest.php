<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\SpartaConnection;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

function spartaRoute(string $action, Organization $organization): string
{
    return route("integrations.sparta.{$action}", ['organization' => $organization->slug]);
}

function flashedSpartaKey(): string
{
    $key = session()->get(SessionKey::FLASH_DATA, [])['spartaApiKey'] ?? null;

    expect($key)->toBeString()->toMatch('/^chr_[A-Za-z0-9]{48}$/');

    return $key;
}

function spartaConnectionOf(Organization $organization): ?SpartaConnection
{
    return $organization->run(fn() => SpartaConnection::query()->first());
}

test('the owner generates the sparta key and gets it once', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->from(route('integrations.index', ['organization' => $organization->slug]))
        ->post(spartaRoute('store', $organization))
        ->assertRedirect(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Sparta key generated']);

    $key        = flashedSpartaKey();
    $connection = spartaConnectionOf($organization);

    expect($connection->key_hash)->toBe(hash('sha256', $key))
        ->and($connection->connected_by_user_id)->toBe($owner->id);
});

test('connecting twice keeps the existing connection', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $existing     = $organization->run(fn() => SpartaConnection::factory()->create(['connected_by_user_id' => $owner->id]));

    actingAs($owner)
        ->post(spartaRoute('store', $organization))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Sparta is already connected.'])
        ->assertInertiaFlashMissing('spartaApiKey');

    expect($organization->run(fn() => SpartaConnection::query()->count()))->toBe(1)
        ->and(spartaConnectionOf($organization)->key_hash)->toBe($existing->key_hash);
});

test('an admin regenerates the key and the old one stops matching', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $oldKey       = SpartaConnection::generateKey();

    $organization->run(fn() => SpartaConnection::factory()->withKey($oldKey)->create(['connected_by_user_id' => $owner->id]));

    actingAs($admin)
        ->put(spartaRoute('update', $organization))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Sparta key regenerated']);

    $newKey     = flashedSpartaKey();
    $connection = spartaConnectionOf($organization);

    expect($newKey)->not->toBe($oldKey)
        ->and($connection->key_hash)->toBe(hash('sha256', $newKey))
        ->and($connection->key_hash)->not->toBe(hash('sha256', $oldKey))
        ->and($connection->connected_by_user_id)->toBe($admin->id);
});

test('the owner invalidates the sparta key', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => SpartaConnection::factory()->create(['connected_by_user_id' => $owner->id]));

    actingAs($owner)
        ->delete(spartaRoute('destroy', $organization))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Sparta key invalidated']);

    expect(spartaConnectionOf($organization))->toBeNull();
});

test('regenerating or disconnecting without a connection is not found', function (string $method, string $action) {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)->{$method}(spartaRoute($action, $organization))->assertNotFound();
})->with([
    'regenerate' => ['put', 'update'],
    'disconnect' => ['delete', 'destroy'],
]);

test('managers and members are forbidden', function (string $role, string $method, string $action) {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    if ($action !== 'store') {
        $organization->run(fn() => SpartaConnection::factory()->create(['connected_by_user_id' => $owner->id]));
    }

    $before = spartaConnectionOf($organization)?->key_hash;

    actingAs(activeMemberOf($organization, $role))
        ->{$method}(spartaRoute($action, $organization))
        ->assertForbidden();

    expect(spartaConnectionOf($organization)?->key_hash)->toBe($before);
})->with([
    'manager' => DefaultOrganizationRoles::MANAGER,
    'member'  => DefaultOrganizationRoles::MEMBER,
])->with([
    'connect'    => ['post', 'store'],
    'regenerate' => ['put', 'update'],
    'disconnect' => ['delete', 'destroy'],
]);

test('the catalog shows sparta as not connected', function () {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('integrations.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('sparta', null));
});

test('the catalog shows who connected sparta and when it was last used, never the key', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-03 12:00:00'));

    $owner        = User::factory()->withOrganization()->create(['name' => 'Tracy Nice']);
    $organization = $owner->currentOrganization;

    $organization->run(fn() => SpartaConnection::factory()->usedRecently()->create(['connected_by_user_id' => $owner->id]));

    actingAs($owner)
        ->get(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('sparta', [
            'connectedAt' => '2026-11-03T12:00:00.000Z',
            'connectedBy' => 'Tracy Nice',
            'lastUsedAt'  => '2026-11-03T12:00:00.000Z',
        ]));
});

test('the generated key reaches the page as flash data after the redirect', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $index        = route('integrations.index', ['organization' => $organization->slug]);

    $page = actingAs($owner)
        ->from($index)
        ->followingRedirects()
        ->post(spartaRoute('store', $organization))
        ->assertOk()
        ->viewData('page');

    expect($page['component'])->toBe('organization-settings/integrations')
        ->and($page['flash']['spartaApiKey'] ?? null)->toMatch('/^chr_[A-Za-z0-9]{48}$/')
        ->and($page['props'])->not->toHaveKey('spartaApiKey');
});
