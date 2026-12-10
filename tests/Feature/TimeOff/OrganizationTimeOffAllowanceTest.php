<?php

declare(strict_types = 1);

use App\Http\Resources\OrganizationResource;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;

use function Pest\Laravel\actingAs;

/** @return array{Organization, User} organization, owner */
function allowanceFixture(?float $allowanceHours = null): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->forceFill(['time_off_allowance_hours' => $allowanceHours])->save();

    return [$organization, $owner];
}

function saveTimeOffSettings(Organization $organization, User $user, array $data): Illuminate\Testing\TestResponse
{
    return actingAs($user)->put(route('organization.ptoRequests.update', ['organization' => $organization->slug]), [
        'pto_requests_enabled' => true,
        ...$data,
    ]);
}

test('an admin saves the yearly allowance', function (float | int | string $input, string $stored): void {
    [$organization, $owner] = allowanceFixture();

    saveTimeOffSettings($organization, $owner, ['time_off_allowance_hours' => $input])->assertRedirect()->assertSessionHasNoErrors();

    expect($organization->fresh()->time_off_allowance_hours)->toBe($stored);
})->with([[160, '160.00'], [7.5, '7.50'], ['0', '0.00']]);

test('a blank allowance removes the limit', function (): void {
    [$organization, $owner] = allowanceFixture(160);

    saveTimeOffSettings($organization, $owner, ['time_off_allowance_hours' => ''])->assertSessionHasNoErrors();

    expect($organization->fresh()->time_off_allowance_hours)->toBeNull()
        ->and($organization->fresh()->timeOffAllowanceSeconds())->toBeNull();
});

test('an invalid allowance is refused and the previous one is kept', function (mixed $input): void {
    [$organization, $owner] = allowanceFixture(160);

    saveTimeOffSettings($organization, $owner, ['time_off_allowance_hours' => $input])
        ->assertSessionHasErrors('time_off_allowance_hours');

    expect($organization->fresh()->time_off_allowance_hours)->toBe('160.00');
})->with([[-1], ['many'], [1.234], [8785]]);

test('the allowance is stored as a column, not in the data blob', function (): void {
    [$organization, $owner] = allowanceFixture();

    saveTimeOffSettings($organization, $owner, ['time_off_allowance_hours' => 120])->assertSessionHasNoErrors();

    expect(DB::table('organizations')->where('id', $organization->id)->value('time_off_allowance_hours'))->toBe('120.00')
        ->and($organization->fresh()->data)->toBeNull();
});

test('toggling time off without sending an allowance still works', function (): void {
    [$organization, $owner] = allowanceFixture(160);

    saveTimeOffSettings($organization, $owner, ['pto_requests_enabled' => false])->assertSessionHasNoErrors();

    expect($organization->fresh()->allowsPtoRequests())->toBeFalse();
});

test('a member who cannot update the organization cannot change the allowance', function (): void {
    [$organization] = allowanceFixture(160);

    saveTimeOffSettings($organization, activeMemberOf($organization), ['time_off_allowance_hours' => 999])->assertForbidden();

    expect($organization->fresh()->time_off_allowance_hours)->toBe('160.00');
});

test('the organization resource exposes the allowance hours', function (?float $hours, ?float $expected): void {
    [$organization] = allowanceFixture($hours);

    $payload = (new OrganizationResource($organization->fresh()))->toArray(Request::create('/'));

    expect($payload['timeOffAllowanceHours'])->toBe($expected);
})->with([[160.0, 160.0], [7.5, 7.5], [null, null]]);
