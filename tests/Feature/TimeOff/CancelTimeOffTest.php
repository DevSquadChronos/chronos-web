<?php

declare(strict_types = 1);

use App\Enums\PtoRequestStatus;
use App\Events\PtoRequestCancelled;
use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\User;
use Illuminate\Support\Facades\Event;

use function Pest\Laravel\actingAs;

function cancelTimeOffUrl(Organization $organization, PtoRequest $request): string
{
    return route('timeOff.cancel', ['organization' => $organization->slug, 'ptoRequest' => $request->id]);
}

/** @return array{Organization, User} */
function cancelFixture(): array
{
    $owner = User::factory()->withOrganization()->create();

    return [$owner->currentOrganization, activeMemberOf($owner->currentOrganization)];
}

test('a member cancels their own pending request', function (): void {
    [$organization, $member] = cancelFixture();
    $request                 = $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $member->id]));
    Event::fake([PtoRequestCancelled::class]);

    actingAs($member)->post(cancelTimeOffUrl($organization, $request))->assertRedirect();

    expect($organization->run(fn() => $request->fresh()->status))->toBe(PtoRequestStatus::Cancelled);
    Event::assertDispatchedTimes(PtoRequestCancelled::class, 1);
});

test('a decided request cannot be cancelled', function (string $state): void {
    [$organization, $member] = cancelFixture();
    $request                 = $organization->run(fn() => PtoRequest::factory()->{$state}()->create(['user_id' => $member->id]));

    actingAs($member)->post(cancelTimeOffUrl($organization, $request))->assertForbidden();

    expect($organization->run(fn() => $request->fresh()->status))->toBe($request->status);
})->with(['approved', 'declined', 'cancelled']);

test('another member\'s request cannot be cancelled', function (): void {
    [$organization, $member] = cancelFixture();
    $other                   = activeMemberOf($organization);
    $request                 = $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $other->id]));

    actingAs($member)->post(cancelTimeOffUrl($organization, $request))->assertForbidden();

    expect($organization->run(fn() => $request->fresh()->status))->toBe(PtoRequestStatus::Pending);
});

test('cancelling is refused when the organization turned requests off', function (): void {
    [$organization, $member] = cancelFixture();
    $request                 = $organization->run(fn() => PtoRequest::factory()->create(['user_id' => $member->id]));
    $organization->forceFill(['pto_requests_enabled' => false])->save();

    actingAs($member)->post(cancelTimeOffUrl($organization, $request))->assertForbidden();

    expect($organization->run(fn() => $request->fresh()->status))->toBe(PtoRequestStatus::Pending);
});
