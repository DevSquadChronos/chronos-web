<?php

declare(strict_types = 1);

use App\Models\Device;
use App\Models\DeviceCheckIn;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Str;

function deviceUrl(Organization $organization): string
{
    return "/api/organizations/{$organization->slug}/device";
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function devicePayload(array $overrides = []): array
{
    return [
        'identifier'    => '8f0c3a5e-2b1d-4c7a-9e55-0d3b6f1a2c44',
        'computer_name' => 'Anas-MacBook-Pro.local',
        'app_version'   => '0.2.0',
        ...$overrides,
    ];
}

test('the first check-in registers the device and records the current 15-minute slot', function (): void {
    $this->travelTo('2026-12-14 10:42:17');
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(deviceUrl($organization), devicePayload())
        ->assertNoContent();

    $organization->run(function () use ($member, $organization): void {
        $device = Device::query()->sole();

        expect($device->organization_id)->toBe($organization->id)
            ->and($device->user_id)->toBe($member->id)
            ->and($device->identifier)->toBe('8f0c3a5e-2b1d-4c7a-9e55-0d3b6f1a2c44')
            ->and($device->computer_name)->toBe('Anas-MacBook-Pro.local')
            ->and($device->app_version)->toBe('0.2.0')
            ->and(DeviceCheckIn::query()->sole()->seen_at->toDateTimeString())->toBe('2026-12-14 10:30:00');
    });
});

test('checking in again in the same 15-minute slot changes nothing', function (): void {
    $this->travelTo('2026-12-14 10:31:00');
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->putJson(deviceUrl($organization), devicePayload())->assertNoContent();
    $this->travel(13)->minutes();
    $this->withHeaders(tokenHeaderFor($member))->putJson(deviceUrl($organization), devicePayload())->assertNoContent();

    $organization->run(function (): void {
        expect(Device::query()->count())->toBe(1)
            ->and(DeviceCheckIn::query()->count())->toBe(1);
    });
});

test('a check-in in a later slot adds a check-in to the same device', function (): void {
    $this->travelTo('2026-12-14 10:05:00');
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->putJson(deviceUrl($organization), devicePayload())->assertNoContent();
    $this->travel(1)->hour();
    $this->withHeaders(tokenHeaderFor($member))->putJson(deviceUrl($organization), devicePayload())->assertNoContent();

    $organization->run(function (): void {
        expect(Device::query()->count())->toBe(1)
            ->and(DeviceCheckIn::query()->orderBy('seen_at')->pluck('seen_at')->map->toDateTimeString()->all())
            ->toBe(['2026-12-14 10:00:00', '2026-12-14 11:00:00']);
    });
});

test('a new computer name or app version updates the device', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->putJson(deviceUrl($organization), devicePayload())->assertNoContent();
    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(deviceUrl($organization), devicePayload(['computer_name' => 'Ana-Work.local', 'app_version' => '0.3.0']))
        ->assertNoContent();

    $organization->run(function (): void {
        $device = Device::query()->sole();

        expect($device->computer_name)->toBe('Ana-Work.local')
            ->and($device->app_version)->toBe('0.3.0');
    });
});

test('a member using two computers has two devices', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->putJson(deviceUrl($organization), devicePayload())->assertNoContent();
    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(deviceUrl($organization), devicePayload(['identifier' => Str::uuid()->toString()]))
        ->assertNoContent();

    $organization->run(fn() => expect(Device::query()->where('user_id', $member->id)->count())->toBe(2));
});

test('the device always belongs to the signed-in member', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(deviceUrl($organization), devicePayload(['user_id' => $colleague->id]))
        ->assertNoContent();

    $organization->run(fn() => expect(Device::query()->sole()->user_id)->toBe($member->id));
});

test('a deactivated member is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(deviceUrl($organization), devicePayload())
        ->assertForbidden();

    $organization->run(fn() => expect(Device::query()->count())->toBe(0));
});

test('someone outside the organization is refused', function (): void {
    $organization = Organization::factory()->create();
    $outsider     = User::factory()->withOrganization()->create();

    $this->withHeaders(tokenHeaderFor($outsider))
        ->putJson(deviceUrl($organization), devicePayload())
        ->assertForbidden();
});

test('a request without a token is unauthenticated', function (): void {
    $organization = Organization::factory()->create();

    $this->putJson(deviceUrl($organization), devicePayload())->assertUnauthorized();
});

test('invalid device details are rejected', function (array $overrides, string $field): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))
        ->putJson(deviceUrl($organization), devicePayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'missing identifier'     => [['identifier' => null], 'identifier'],
    'identifier not a uuid'  => [['identifier' => 'my-laptop'], 'identifier'],
    'computer name too long' => [['computer_name' => str_repeat('a', 256)], 'computer_name'],
    'app version too long'   => [['app_version' => str_repeat('1', 51)], 'app_version'],
]);
