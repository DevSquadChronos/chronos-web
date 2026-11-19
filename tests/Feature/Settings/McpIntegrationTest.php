<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use App\Support\McpToken;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\actingAs;

function mcpIntegrationRoute(string $action, Organization $organization): string
{
    return route("integrations.mcp.{$action}", ['organization' => $organization->slug]);
}

function mcpTokensOf(User $user): int
{
    return $user->tokens()->where('name', McpToken::NAME)->count();
}

test('a member creates an mcp token and sees it once', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    actingAs($member)
        ->from(route('integrations.index', ['organization' => $organization->slug]))
        ->post(mcpIntegrationRoute('store', $organization))
        ->assertRedirect(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'MCP token created']);

    $plainToken = session()->get(SessionKey::FLASH_DATA, [])['mcpToken'] ?? null;
    $token      = PersonalAccessToken::findToken((string) $plainToken);

    expect($token?->tokenable_id)->toBe($member->id)
        ->and($token?->abilities)->toBe([McpToken::abilityFor($organization)])
        ->and($token?->expires_at?->toDateTimeString())->toBe(now()->addDays(McpToken::LIFETIME_DAYS)->toDateTimeString());

    actingAs($member)
        ->get(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('mcp.url', route('mcp.chronos', ['organization' => $organization->slug]))
            ->whereNot('mcp.token', null)
            ->where('mcp.token.lastUsedAt', null));
});

test('creating a new token replaces the previous one', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $oldToken     = mcpTokenFor($owner, $organization);

    actingAs($owner)->post(mcpIntegrationRoute('store', $organization))->assertRedirect();

    expect(mcpTokensOf($owner))->toBe(1)
        ->and(PersonalAccessToken::findToken($oldToken))->toBeNull();
});

test('revoking removes only the mcp token for this organization', function (): void {
    $owner             = User::factory()->withOrganization()->create();
    $organization      = $owner->currentOrganization;
    $otherOrganization = User::factory()->withOrganization()->create()->currentOrganization;
    $desktopToken      = $owner->createToken('dtt-app')->plainTextToken;

    $otherOrganization->users()->attach($owner, ['role_id' => $otherOrganization->roleIdFor('member')]);

    mcpTokenFor($owner, $organization);
    $otherOrganizationToken = mcpTokenFor($owner, $otherOrganization);

    actingAs($owner)
        ->delete(mcpIntegrationRoute('destroy', $organization))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'MCP token revoked']);

    expect(mcpTokensOf($owner))->toBe(1)
        ->and(PersonalAccessToken::findToken($otherOrganizationToken))->not->toBeNull()
        ->and(PersonalAccessToken::findToken($desktopToken))->not->toBeNull();

    actingAs($owner)
        ->get(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('mcp.token', null));
});

test('guests are redirected to login', function (string $method, string $action): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;

    $this->{$method}(mcpIntegrationRoute($action, $organization))->assertRedirect(route('login'));
})->with([
    'store'   => ['post', 'store'],
    'destroy' => ['delete', 'destroy'],
]);

test('an impersonation session cannot create or revoke an mcp token', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $existing     = mcpTokenFor($member, $organization);

    actingAs($member)->withSession(['impersonate' => $member->id])->post(mcpIntegrationRoute('store', $organization))->assertForbidden();
    actingAs($member)->withSession(['impersonate' => $member->id])->delete(mcpIntegrationRoute('destroy', $organization))->assertForbidden();

    expect(mcpTokensOf($member))->toBe(1)
        ->and(PersonalAccessToken::findToken($existing))->not->toBeNull();

    actingAs($member)
        ->withSession(['impersonate' => $member->id])
        ->get(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('mcp.canManage', false));
});

test('an expired token is shown as no token and the card shows when it expires', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    mcpTokenFor($owner, $organization);

    $expiresAt = $owner->tokens()->sole()->created_at?->addMinutes((int) config('sanctum.expiration'))->toIso8601ZuluString('millisecond');

    actingAs($owner)
        ->get(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('mcp.canManage', true)
            ->where('mcp.token.expiresAt', $expiresAt));

    $this->travel((int) config('sanctum.expiration') + 1)->minutes();

    actingAs($owner)
        ->get(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('mcp.token', null));
});

test('the card hides a token as soon as the sanctum guard would refuse it', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    mcpTokenFor($owner, $organization);
    $owner->tokens()->sole()->forceFill(['expires_at' => now()->addDay()])->save();

    actingAs($owner)
        ->get(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('mcp.token.expiresAt', now()->addDay()->startOfSecond()->toIso8601ZuluString('millisecond')));

    $this->travel(1)->day();

    actingAs($owner)
        ->get(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('mcp.token', null));
});
