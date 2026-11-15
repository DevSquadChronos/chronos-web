<?php

declare(strict_types = 1);

use App\Models\User;

use function Pest\Laravel\getJson;

test('an mcp token lists the read-only chronos tools', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $tools = mcpRequest($organization, mcpTokenFor($owner, $organization), 'tools/list')
        ->assertOk()
        ->json('result.tools');

    expect(array_column($tools, 'name'))->toEqualCanonicalizing([
        'list-projects',
        'list-people',
        'tracked-time-report',
        'task-effort-vs-estimate',
        'records-needing-review',
    ])
        ->and(array_column(array_column($tools, 'annotations'), 'readOnlyHint'))->each->toBeTrue();
});

test('a request without a token is unauthorized', function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;

    mcpRequest($organization, null, 'tools/list')->assertUnauthorized();
});

test('a desktop token cannot use the mcp server', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    mcpRequest($organization, $owner->createToken('dtt-app')->plainTextToken, 'tools/list')->assertForbidden();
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

test('an mcp token cannot call the desktop api', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    getJson(route('api.auth.me'), ['Authorization' => 'Bearer ' . mcpTokenFor($owner, $organization)])->assertForbidden();
    getJson(route('api.auth.me'), tokenHeaderFor($owner))->assertOk();
});
