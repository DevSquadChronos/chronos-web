<?php

declare(strict_types = 1);

use App\Models\Organization;

function memberTimezoneUrl(Organization | string $organization): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return "/api/organizations/{$slug}/timezone";
}

test('a member with no custom timezone gets a null custom and nothing else', function (): void {
    $organization = Organization::factory()->inTimezone('America/New_York')->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(memberTimezoneUrl($organization));

    $response->assertOk()->assertExactJson(['custom' => null]);
});

test('a custom timezone is returned as the only key', function (): void {
    $organization = Organization::factory()->inTimezone('America/New_York')->create();
    $member       = activeMemberOf($organization);
    $member->update(['timezone' => 'America/Sao_Paulo']);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(memberTimezoneUrl($organization));

    $response->assertOk()->assertExactJson(['custom' => 'America/Sao_Paulo']);
});

test('a stored timezone that is no longer a valid identifier is reported as unset', function (): void {
    $organization = Organization::factory()->inTimezone('Europe/Lisbon')->create();
    $member       = activeMemberOf($organization);
    $member->update(['timezone' => 'Mars/Olympus']);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(memberTimezoneUrl($organization));

    $response->assertOk()->assertExactJson(['custom' => null]);
});

test('putting a timezone stores it and returns only the custom key', function (): void {
    $organization = Organization::factory()->inTimezone('America/New_York')->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->putJson(memberTimezoneUrl($organization), ['timezone' => 'Asia/Tokyo']);

    $response->assertOk()->assertExactJson(['custom' => 'Asia/Tokyo']);
    expect($member->fresh()->timezone)->toBe('Asia/Tokyo');
});

test('putting null clears the custom timezone and returns a null custom', function (): void {
    $organization = Organization::factory()->inTimezone('America/New_York')->create();
    $member       = activeMemberOf($organization);
    $member->update(['timezone' => 'Asia/Tokyo']);

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->putJson(memberTimezoneUrl($organization), ['timezone' => null]);

    $response->assertOk()->assertExactJson(['custom' => null]);
    expect($member->fresh()->timezone)->toBeNull();
});

test('a timezone change never touches the organization or other members', function (): void {
    $organization = Organization::factory()->inTimezone('America/New_York')->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(memberTimezoneUrl($organization), ['timezone' => 'Asia/Tokyo'])
        ->assertOk();

    expect($organization->fresh()->timezone)->toBe('America/New_York')
        ->and($colleague->fresh()->timezone)->toBeNull();
});

test('putting an invalid or missing timezone is rejected with 422 and changes nothing', function (mixed $payload): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $member->update(['timezone' => 'Asia/Tokyo']);

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->putJson(memberTimezoneUrl($organization), $payload);

    $response->assertUnprocessable()->assertJsonValidationErrors('timezone');
    expect($member->fresh()->timezone)->toBe('Asia/Tokyo');
})->with([
    'unknown identifier' => [['timezone' => 'Mars/Olympus']],
    'not a string'       => [['timezone' => 123]],
    'key omitted'        => [[]],
]);

test('an unauthenticated request is refused with 401', function (): void {
    $organization = Organization::factory()->create();

    $this->getJson(memberTimezoneUrl($organization))->assertUnauthorized();
    $this->putJson(memberTimezoneUrl($organization), ['timezone' => 'Asia/Tokyo'])->assertUnauthorized();
});

test('a member of another organization is refused with 403 and nothing is stored', function (): void {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $this->withHeaders(tokenHeaderFor($outsider))
        ->getJson(memberTimezoneUrl($organization))
        ->assertForbidden();

    $this->withHeaders(tokenHeaderFor($outsider))
        ->putJson(memberTimezoneUrl($organization), ['timezone' => 'Asia/Tokyo'])
        ->assertForbidden();

    expect($outsider->fresh()->timezone)->toBeNull();
});

test('a deactivated member is refused with 403', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(memberTimezoneUrl($organization), ['timezone' => 'Asia/Tokyo'])
        ->assertForbidden();

    expect($member->fresh()->timezone)->toBeNull();
});

test('an unknown organization slug is refused with 404', function (): void {
    $member = activeMemberOf(Organization::factory()->create());

    $this->withHeaders(tokenHeaderFor($member))
        ->getJson(memberTimezoneUrl('not-a-real-slug'))
        ->assertNotFound();
});
