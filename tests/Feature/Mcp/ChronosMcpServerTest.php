<?php

declare(strict_types = 1);

use App\Models\User;
use Laravel\Fortify\Fortify;

use function Pest\Laravel\getJson;
use function Pest\Laravel\post;

test('an mcp token lists the chronos tools, with only the ones that change time marked as such', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $tools = collect(mcpRequest($organization, mcpTokenFor($owner, $organization), 'tools/list')
        ->assertOk()
        ->json('result.tools'))
        ->mapWithKeys(fn(array $tool) => [$tool['name'] => $tool['annotations'] ?? []]);

    $actions = ['start-timer', 'pause-timer', 'edit-time-entry'];

    expect($tools->keys()->all())->toEqualCanonicalizing([
        'list-projects',
        'list-people',
        'tracked-time-report',
        'task-effort-vs-estimate',
        'records-needing-review',
        'get-timer',
        'list-my-tasks',
        'list-time-entries',
        ...$actions,
    ])
        ->and($tools->except($actions)->pluck('readOnlyHint')->all())->each->toBeTrue()
        ->and($tools->only($actions)->pluck('readOnlyHint')->filter()->all())->toBeEmpty()
        ->and($tools->get('start-timer'))->toMatchArray(['destructiveHint' => false, 'idempotentHint' => true])
        ->and($tools->get('pause-timer'))->toMatchArray(['destructiveHint' => false, 'idempotentHint' => true])
        ->and($tools->get('edit-time-entry'))->toMatchArray(['destructiveHint' => true]);
});

test('a request without a token is unauthorized', function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;

    mcpRequest($organization, null, 'tools/list')->assertUnauthorized();
});

test('a desktop token cannot use the mcp server', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    mcpRequest($organization, $owner->createToken('chronos-app')->plainTextToken, 'tools/list')->assertForbidden();
});

test('mcp errors stay json for clients that also accept html', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $stranger     = User::factory()->withOrganization()->create()->currentOrganization;
    $request      = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'];
    $headers      = fn(string $token): array => ['Accept' => '*/*', 'Authorization' => "Bearer {$token}"];

    post(route('mcp.chronos', ['organization' => $stranger->slug]), $request, $headers(mcpTokenFor($owner, $organization)))
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json');

    app('auth')->forgetGuards();

    post(route('mcp.chronos', ['organization' => $organization->slug]), $request, $headers($owner->createToken('chronos-app')->plainTextToken))
        ->assertForbidden()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('message', 'This token cannot access this Chronos organization through MCP.');
});

test("a token made for one organization cannot read another of the user's organizations", function (): void {
    $owner              = User::factory()->withOrganization()->create();
    $firstOrganization  = $owner->currentOrganization;
    $secondOrganization = User::factory()->withOrganization()->create()->currentOrganization;

    $secondOrganization->users()->attach($owner, ['role_id' => $secondOrganization->roleIdFor('owner')]);

    mcpRequest($secondOrganization, mcpTokenFor($owner, $firstOrganization), 'tools/list')->assertForbidden();
});

test('a deactivated member gets a 404 even with a valid token', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $token        = mcpTokenFor($member, $organization);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    mcpRequest($organization, $token, 'tools/list')->assertNotFound();
});

test('an mcp token stops working when the organization starts requiring two-factor, until the person turns it on', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $token        = mcpTokenFor($owner, $organization);

    $organization->forceFill(['two_factor_required_at' => now()])->save();

    mcpRequest($organization, $token, 'tools/list')
        ->assertForbidden()
        ->assertJsonPath('message', 'This Chronos organization requires two-factor authentication. Turn it on in your Chronos account to use MCP.');

    $owner->forceFill([
        'two_factor_secret'       => Fortify::currentEncrypter()->encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_confirmed_at' => now(),
    ])->save();

    mcpRequest($organization, $token, 'tools/list')->assertOk();
});

test('an mcp token cannot call the desktop api', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    getJson(route('api.auth.me'), ['Authorization' => 'Bearer ' . mcpTokenFor($owner, $organization)])->assertForbidden();
    getJson(route('api.auth.me'), tokenHeaderFor($owner))->assertOk();
});

test('each person can make 120 mcp calls per minute', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $ownerToken   = mcpTokenFor($owner, $organization);
    $member       = activeMemberOf($organization);

    foreach (range(1, 120) as $attempt) {
        mcpRequest($organization, $ownerToken, 'tools/list')->assertOk();
    }

    mcpRequest($organization, $ownerToken, 'tools/list')->assertTooManyRequests();
    mcpRequest($organization, mcpTokenFor($member, $organization), 'tools/list')->assertOk();

    $this->travel(1)->minute();

    mcpRequest($organization, $ownerToken, 'tools/list')->assertOk();
});
