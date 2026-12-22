<?php

declare(strict_types = 1);

use App\Actions\Organizations\TransferOrganizationOwnership;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Notifications\OrganizationOwnershipTransferred;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

beforeEach(fn() => Notification::fake());

function transferOwnershipUrl(Organization $organization): string
{
    return route('organization.ownership.update', ['organization' => $organization->slug]);
}

test('an owner transfers ownership to an active member and becomes an admin', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    actingAs($owner)
        ->put(transferOwnershipUrl($organization), ['user_id' => $member->id, 'password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect($organization->dashboardUrl());

    expect($member->fresh()->organizationRoleSlug($organization))->toBe(DefaultOrganizationRoles::OWNER)
        ->and($owner->fresh()->organizationRoleSlug($organization))->toBe(DefaultOrganizationRoles::ADMIN)
        ->and(ownerCountOf($organization))->toBe(1);

    Notification::assertSentTo($member, OrganizationOwnershipTransferred::class);
    Notification::assertSentTo($owner, OrganizationOwnershipTransferred::class);
    Notification::assertCount(2);
});

test('an owner without a password transfers ownership without a password step', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $owner->forceFill(['password' => null])->save();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    actingAs($owner)
        ->put(transferOwnershipUrl($organization), ['user_id' => $member->id])
        ->assertSessionHasNoErrors()
        ->assertRedirect($organization->dashboardUrl());

    expect($member->fresh()->organizationRoleSlug($organization))->toBe(DefaultOrganizationRoles::OWNER);
});

test('a wrong password does not transfer ownership', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    actingAs($owner)
        ->put(transferOwnershipUrl($organization), ['user_id' => $member->id, 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['password' => 'The password is incorrect.']);

    expect($owner->fresh()->organizationRoleSlug($organization))->toBe(DefaultOrganizationRoles::OWNER)
        ->and($member->fresh()->organizationRoleSlug($organization))->toBe(DefaultOrganizationRoles::MEMBER);

    Notification::assertNothingSent();
});

test('a member who is not the owner cannot transfer ownership', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $actor        = activeMemberOf($organization, $role);
    $member       = activeMemberOf($organization);

    actingAs($actor)
        ->put(transferOwnershipUrl($organization), ['user_id' => $member->id, 'password' => 'password'])
        ->assertForbidden();

    expect($owner->fresh()->organizationRoleSlug($organization))->toBe(DefaultOrganizationRoles::OWNER)
        ->and($member->fresh()->organizationRoleSlug($organization))->toBe(DefaultOrganizationRoles::MEMBER);

    Notification::assertNothingSent();
})->with([
    'admin'   => DefaultOrganizationRoles::ADMIN,
    'manager' => DefaultOrganizationRoles::MANAGER,
    'member'  => DefaultOrganizationRoles::MEMBER,
]);

test('ownership cannot be transferred to an ineligible user', function (Closure $makeTarget): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $target       = $makeTarget($organization, $owner);

    actingAs($owner)
        ->put(transferOwnershipUrl($organization), ['user_id' => $target->id, 'password' => 'password'])
        ->assertSessionHasErrors('user_id');

    expect($owner->fresh()->organizationRoleSlug($organization))->toBe(DefaultOrganizationRoles::OWNER)
        ->and(ownerCountOf($organization))->toBe(1);

    Notification::assertNothingSent();
})->with([
    'the owner themselves' => fn(Organization $organization, User $owner): User => $owner,
    'a deactivated member' => function (Organization $organization): User {
        $member = activeMemberOf($organization);
        OrganizationUser::query()->forMember($organization, $member)->firstOrFail()->deactivate();

        return $member;
    },
    'a user outside the organization' => fn(): User => User::factory()->create(),
]);

test('the user_id is required', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->put(transferOwnershipUrl($organization), ['password' => 'password'])
        ->assertSessionHasErrors('user_id');
});

test('after a transfer only the new owner can open the danger zone', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    actingAs($owner)
        ->put(transferOwnershipUrl($organization), ['user_id' => $member->id, 'password' => 'password'])
        ->assertSessionHasNoErrors();

    $dangerZone = route('organization.dangerZone', ['organization' => $organization->slug]);

    actingAs($owner->fresh())->get($dangerZone)->assertForbidden();
    actingAs($member->fresh())->get($dangerZone)->assertOk();
});

test('a second transfer by the previous owner is refused and one owner remains', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $first        = activeMemberOf($organization);
    $second       = activeMemberOf($organization);
    $transfer     = app(TransferOrganizationOwnership::class);

    $transfer->handle($organization, $owner, $first);

    expect(fn() => $transfer->handle($organization, $owner, $second))->toThrow(AuthorizationException::class)
        ->and($first->fresh()->organizationRoleSlug($organization))->toBe(DefaultOrganizationRoles::OWNER)
        ->and($second->fresh()->organizationRoleSlug($organization))->toBe(DefaultOrganizationRoles::MEMBER)
        ->and(ownerCountOf($organization))->toBe(1);
});

test('transfer attempts are rate limited', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    foreach (range(1, 10) as $attempt) {
        actingAs($owner)->put(transferOwnershipUrl($organization), ['user_id' => $member->id, 'password' => 'wrong-password']);
    }

    actingAs($owner)
        ->put(transferOwnershipUrl($organization), ['user_id' => $member->id, 'password' => 'password'])
        ->assertTooManyRequests();
});

test('the danger zone lists active members other than the owner as transfer candidates', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $zed          = activeMemberOf($organization);
    $zed->update(['name' => 'Zed Active']);
    $amy = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $amy->update(['name' => 'Amy Active']);
    $gone = activeMemberOf($organization);
    OrganizationUser::query()->forMember($organization, $gone)->firstOrFail()->deactivate();

    actingAs($owner)
        ->get(route('organization.dangerZone', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->component('organization-settings/danger-zone')
            ->where('hasPassword', true)
            ->has('transferCandidates', 2)
            ->where('transferCandidates.0', ['id' => $amy->id, 'name' => 'Amy Active', 'email' => $amy->email, 'role' => 'Workspace Admin'])
            ->where('transferCandidates.1.id', $zed->id));
});

test('the danger zone tells the page when the owner has no password', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $owner->forceFill(['password' => null])->save();

    actingAs($owner)
        ->get(route('organization.dangerZone', ['organization' => $owner->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('hasPassword', false)
            ->has('transferCandidates', 0));
});

function expectTransferRefused(Organization $organization, User $owner, User $candidate): void
{
    expect(fn() => app(TransferOrganizationOwnership::class)->handle($organization, $owner, $candidate))
        ->toThrow(ValidationException::class, 'The selected member can no longer become the owner.')
        ->and($owner->fresh()->organizationRoleSlug($organization))->toBe(DefaultOrganizationRoles::OWNER)
        ->and(ownerCountOf($organization))->toBe(1);

    Notification::assertNothingSent();
}

test('someone who left the organization before the transfer ran does not become the owner', function (): void {
    $owner = User::factory()->withOrganization()->create();

    expectTransferRefused($owner->currentOrganization, $owner, User::factory()->create());
});

test('a member deactivated before the transfer ran does not become the owner', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    OrganizationUser::query()->where('organization_id', $organization->id)->where('user_id', $member->id)->update(['deactivated_at' => now()]);

    expectTransferRefused($organization, $owner, $member);
});

test('an owner cannot transfer the organization to themselves', function (): void {
    $owner = User::factory()->withOrganization()->create();

    expectTransferRefused($owner->currentOrganization, $owner, $owner);
});
