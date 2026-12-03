<?php

declare(strict_types = 1);

use App\Actions\Users\DeleteAccount;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Notifications\OrganizationOwnershipTransferred;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

beforeEach(fn() => Notification::fake());

function organizationOwnedBy(User $owner): Organization
{
    $organization = Organization::factory()->create();
    $organization->addOwner($owner);

    return $organization;
}

function deactivatedMemberOf(Organization $organization): User
{
    $member = activeMemberOf($organization);
    OrganizationUser::query()->forMember($organization, $member)->firstOrFail()->deactivate();

    return $member;
}

function ownersOf(Organization $organization): int
{
    return OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('role_id', $organization->roleIdFor(DefaultOrganizationRoles::OWNER))
        ->count();
}

test('the danger zone lists each owned organization with other active members and its candidates', function (): void {
    $owner        = User::factory()->create();
    $organization = organizationOwnedBy($owner);
    $zoe          = activeMemberOf($organization);
    $zoe->update(['name' => 'Zoe Zimmer']);
    $adam = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $adam->update(['name' => 'Adam Abbott']);
    deactivatedMemberOf($organization);
    organizationOwnedBy($owner);

    actingAs($owner)
        ->get(route('profile.dangerZone'))
        ->assertInertia(fn(Assert $page) => $page
            ->has('ownershipTransfers', 1)
            ->where('ownershipTransfers.0.organization.id', $organization->id)
            ->where('ownershipTransfers.0.organization.name', $organization->name)
            ->has('ownershipTransfers.0.candidates', 2)
            ->where('ownershipTransfers.0.candidates.0', ['id' => $adam->id, 'name' => 'Adam Abbott', 'email' => $adam->email, 'role' => 'Workspace Admin'])
            ->where('ownershipTransfers.0.candidates.1.id', $zoe->id)
            ->where('ownershipTransfers.0.candidates.1.role', 'Developer'));
});

test('an owner hands their organization to an active member and their account is deleted', function (): void {
    $owner        = User::factory()->create();
    $organization = organizationOwnedBy($owner);
    $newOwner     = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $bystander    = activeMemberOf($organization);

    actingAs($owner)
        ->delete(route('profile.destroy'), [
            'password'   => 'password',
            'new_owners' => [$organization->id => $newOwner->id],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/');

    expect($owner->fresh())->toBeNull()
        ->and(OrganizationUser::roleSlugOf($organization, $newOwner))->toBe(DefaultOrganizationRoles::OWNER)
        ->and(OrganizationUser::roleSlugOf($organization, $bystander))->toBe(DefaultOrganizationRoles::MEMBER)
        ->and(ownersOf($organization))->toBe(1);

    Notification::assertSentTo(
        $newOwner,
        OrganizationOwnershipTransferred::class,
        fn(OrganizationOwnershipTransferred $notification): bool => str_contains(
            (string) $notification->toMail($newOwner)->render(),
            'deleted their Chronos account',
        ),
    );
    Notification::assertCount(1);
});

test('an owner cannot delete their account without choosing a new owner', function (): void {
    $owner        = User::factory()->create();
    $organization = organizationOwnedBy($owner);
    activeMemberOf($organization);

    actingAs($owner)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasErrors("new_owners.{$organization->id}");

    expect($owner->fresh())->not->toBeNull()
        ->and(OrganizationUser::roleSlugOf($organization, $owner))->toBe(DefaultOrganizationRoles::OWNER);

    Notification::assertNothingSent();
});

test('an owner cannot pick an ineligible new owner', function (string $candidate): void {
    $owner        = User::factory()->create();
    $organization = organizationOwnedBy($owner);
    activeMemberOf($organization);

    $candidateId = match ($candidate) {
        'self'        => $owner->id,
        'deactivated' => deactivatedMemberOf($organization)->id,
        'non-member'  => User::factory()->create()->id,
    };

    actingAs($owner)
        ->delete(route('profile.destroy'), [
            'password'   => 'password',
            'new_owners' => [$organization->id => $candidateId],
        ])
        ->assertSessionHasErrors("new_owners.{$organization->id}");

    expect($owner->fresh())->not->toBeNull()
        ->and(ownersOf($organization))->toBe(1)
        ->and(OrganizationUser::roleSlugOf($organization, $owner))->toBe(DefaultOrganizationRoles::OWNER);

    Notification::assertNothingSent();
})->with(['self', 'deactivated', 'non-member']);

test('a user with nothing to hand over deletes their account without a transfer step', function (string $situation): void {
    $user         = User::factory()->create();
    $organization = match ($situation) {
        'not an owner'                            => User::factory()->withOrganization()->create()->currentOrganization,
        'sole member', 'only deactivated members' => organizationOwnedBy($user),
    };

    if ($situation === 'not an owner') {
        $organization->users()->attach($user, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);
    }

    $deactivated = $situation === 'only deactivated members' ? deactivatedMemberOf($organization) : null;

    actingAs($user)
        ->get(route('profile.dangerZone'))
        ->assertInertia(fn(Assert $page) => $page->where('ownershipTransfers', []));

    actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/');

    expect($user->fresh())->toBeNull()
        ->and($organization->fresh())->not->toBeNull();

    if ($deactivated !== null) {
        expect(OrganizationUser::roleSlugOf($organization, $deactivated))->toBe(DefaultOrganizationRoles::MEMBER);
    }

    Notification::assertNothingSent();
})->with(['not an owner', 'sole member', 'only deactivated members']);

test('a new owner chosen for an organization the user does not own is ignored', function (): void {
    $user         = User::factory()->create();
    $organization = User::factory()->withOrganization()->create()->currentOrganization;
    $organization->users()->attach($user, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $member = activeMemberOf($organization);

    actingAs($user)
        ->delete(route('profile.destroy'), [
            'password'   => 'password',
            'new_owners' => [$organization->id => $member->id],
        ])
        ->assertSessionHasNoErrors();

    expect($user->fresh())->toBeNull()
        ->and(OrganizationUser::roleSlugOf($organization, $member))->toBe(DefaultOrganizationRoles::MEMBER)
        ->and(ownersOf($organization))->toBe(1);
});

test('the same person can receive several organizations and gets one email for each', function (): void {
    $owner  = User::factory()->create();
    $first  = organizationOwnedBy($owner);
    $second = organizationOwnedBy($owner);
    $heir   = activeMemberOf($first);
    $second->users()->attach($heir, ['role_id' => $second->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($owner)
        ->delete(route('profile.destroy'), [
            'password'   => 'password',
            'new_owners' => [$first->id => $heir->id, $second->id => $heir->id],
        ])
        ->assertSessionHasNoErrors();

    expect(OrganizationUser::roleSlugOf($first, $heir))->toBe(DefaultOrganizationRoles::OWNER)
        ->and(OrganizationUser::roleSlugOf($second, $heir))->toBe(DefaultOrganizationRoles::OWNER)
        ->and(ownersOf($first))->toBe(1)
        ->and(ownersOf($second))->toBe(1);

    Notification::assertSentToTimes($heir, OrganizationOwnershipTransferred::class, 2);
    Notification::assertCount(2);
});

test('each organization goes to the person chosen for it', function (): void {
    $owner      = User::factory()->create();
    $first      = organizationOwnedBy($owner);
    $second     = organizationOwnedBy($owner);
    $firstHeir  = activeMemberOf($first);
    $secondHeir = activeMemberOf($second);
    $second->users()->attach($firstHeir, ['role_id' => $second->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->delete(route('profile.destroy'), [
            'password'   => 'password',
            'new_owners' => [$first->id => $firstHeir->id, $second->id => $secondHeir->id],
        ])
        ->assertSessionHasNoErrors();

    expect(OrganizationUser::roleSlugOf($first, $firstHeir))->toBe(DefaultOrganizationRoles::OWNER)
        ->and(OrganizationUser::roleSlugOf($second, $secondHeir))->toBe(DefaultOrganizationRoles::OWNER)
        ->and(OrganizationUser::roleSlugOf($second, $firstHeir))->toBe(DefaultOrganizationRoles::MEMBER);

    Notification::assertSentToTimes($firstHeir, OrganizationOwnershipTransferred::class, 1);
    Notification::assertSentToTimes($secondHeir, OrganizationOwnershipTransferred::class, 1);
});

test('a missing choice for one of several organizations blocks every transfer', function (): void {
    $owner  = User::factory()->create();
    $first  = organizationOwnedBy($owner);
    $second = organizationOwnedBy($owner);
    $heir   = activeMemberOf($first);
    activeMemberOf($second);

    actingAs($owner)
        ->delete(route('profile.destroy'), [
            'password'   => 'password',
            'new_owners' => [$first->id => $heir->id],
        ])
        ->assertSessionHasErrors("new_owners.{$second->id}")
        ->assertSessionDoesntHaveErrors("new_owners.{$first->id}");

    expect($owner->fresh())->not->toBeNull()
        ->and(OrganizationUser::roleSlugOf($first, $heir))->toBe(DefaultOrganizationRoles::MEMBER);

    Notification::assertNothingSent();
});

test('a wrong password changes no ownership and sends no email', function (): void {
    $owner        = User::factory()->create();
    $organization = organizationOwnedBy($owner);
    $heir         = activeMemberOf($organization);

    actingAs($owner)
        ->delete(route('profile.destroy'), [
            'password'   => 'wrong-password',
            'new_owners' => [$organization->id => $heir->id],
        ])
        ->assertSessionHasErrors('password');

    expect($owner->fresh())->not->toBeNull()
        ->and(OrganizationUser::roleSlugOf($organization, $heir))->toBe(DefaultOrganizationRoles::MEMBER);

    Notification::assertNothingSent();
});

test('a new owner deactivated before the deletion runs rolls everything back', function (): void {
    $owner  = User::factory()->create();
    $first  = organizationOwnedBy($owner);
    $second = organizationOwnedBy($owner);
    $heir   = activeMemberOf($first);
    $late   = activeMemberOf($second);
    OrganizationUser::query()->forMember($second, $late)->firstOrFail()->deactivate();
    activeMemberOf($second);

    expect(fn() => app(DeleteAccount::class)->handle($owner, [$first->id => $heir->id, $second->id => $late->id]))
        ->toThrow(ValidationException::class)
        ->and($owner->fresh())->not->toBeNull()
        ->and(OrganizationUser::roleSlugOf($first, $heir))->toBe(DefaultOrganizationRoles::MEMBER)
        ->and(OrganizationUser::roleSlugOf($first, $owner))->toBe(DefaultOrganizationRoles::OWNER);

    Notification::assertNothingSent();
});

test('an organization that gained a member after validation still needs a new owner', function (): void {
    $owner        = User::factory()->create();
    $organization = organizationOwnedBy($owner);
    activeMemberOf($organization);

    try {
        app(DeleteAccount::class)->handle($owner, []);
        $this->fail('Expected a validation error.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey("new_owners.{$organization->id}");
    }

    expect($owner->fresh())->not->toBeNull();
});

test('the icon file is kept when the deletion fails and removed when it succeeds', function (): void {
    Storage::fake('local');
    $owner        = User::factory()->withUploadedAvatar('avatars/1/icon.webp')->create();
    $organization = organizationOwnedBy($owner);
    $heir         = activeMemberOf($organization);
    Storage::disk('local')->put('avatars/1/icon.webp', 'fake-bytes');

    actingAs($owner)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasErrors("new_owners.{$organization->id}");

    Storage::disk('local')->assertExists('avatars/1/icon.webp');

    actingAs($owner)
        ->delete(route('profile.destroy'), [
            'password'   => 'password',
            'new_owners' => [$organization->id => $heir->id],
        ])
        ->assertSessionHasNoErrors();

    Storage::disk('local')->assertMissing('avatars/1/icon.webp');
});

test('an owner without a password hands over and deletes without a password', function (): void {
    $owner        = User::factory()->create(['password' => null]);
    $organization = organizationOwnedBy($owner);
    $heir         = activeMemberOf($organization);

    actingAs($owner)
        ->delete(route('profile.destroy'), ['new_owners' => [$organization->id => $heir->id]])
        ->assertSessionHasNoErrors()
        ->assertRedirect('/');

    expect($owner->fresh())->toBeNull()
        ->and(OrganizationUser::roleSlugOf($organization, $heir))->toBe(DefaultOrganizationRoles::OWNER);
});

test('an account cannot be deleted during an impersonation session', function (bool $isOwner): void {
    $admin        = User::factory()->create();
    $target       = User::factory()->create(['password' => null]);
    $organization = $isOwner ? organizationOwnedBy($target) : null;
    $heir         = $organization !== null ? activeMemberOf($organization) : null;

    actingAs($admin)
        ->withSession(['impersonate' => $target->id])
        ->delete(route('profile.destroy'), $organization !== null ? ['new_owners' => [$organization->id => $heir->id]] : [])
        ->assertForbidden();

    expect($target->fresh())->not->toBeNull();

    if ($organization !== null) {
        expect(OrganizationUser::roleSlugOf($organization, $target))->toBe(DefaultOrganizationRoles::OWNER);
    }

    Notification::assertNothingSent();
})->with(['owner' => true, 'non-owner' => false]);
