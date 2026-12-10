<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationAllowedDomain;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use App\Support\SelfJoinOffer;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;

use function Pest\Laravel\actingAs;

function organizationAllowing(
    string $domain,
    string $role = DefaultOrganizationRoles::MEMBER,
): Organization {
    $owner = User::factory()->withOrganization()->create();

    OrganizationAllowedDomain::factory()->create([
        'organization_id' => $owner->currentOrganization->id,
        'domain'          => $domain,
        'default_role'    => $role,
        'created_by'      => $owner->id,
    ]);

    return $owner->currentOrganization;
}

function googleUser(string $email): User
{
    return User::factory()->create([
        'email'                   => $email,
        'google_id'               => (string) fake()->randomNumber(9, true),
        'email_verified_at'       => now(),
        'current_organization_id' => null,
    ]);
}

test('a verified google account on an allowed domain is offered the organization', function (): void {
    $organization = organizationAllowing('acme.com');
    $newcomer     = googleUser('newcomer@acme.com');

    actingAs($newcomer)
        ->get(route('join.create'))
        ->assertOk()
        ->assertInertia(fn($page) => $page
            ->component('onboarding/join')
            ->has('organizations', 1)
            ->where('organizations.0.id', $organization->id)
            ->where('emailDomain', 'acme.com'));
});

test('choosing an organization creates a membership with the role the domain names', function (): void {
    $organization = organizationAllowing('acme.com');
    $newcomer     = googleUser('newcomer@acme.com');

    actingAs($newcomer)
        ->post(route('join.store'), ['organization_id' => $organization->id])
        ->assertRedirect($organization->dashboardUrl());

    $membership = OrganizationUser::query()->forMember($organization, $newcomer)->first();

    expect($membership)->not->toBeNull()
        ->and($membership->roleSlug())->toBe(DefaultOrganizationRoles::MEMBER)
        ->and($membership->isDeactivated())->toBeFalse()
        ->and($newcomer->fresh()->current_organization_id)->toBe($organization->id);
});

test('joining through a domain whose default role was deleted grants the default member role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $role         = $organization->run(fn(): Role => Role::factory()->create());

    OrganizationAllowedDomain::factory()->create([
        'organization_id' => $organization->id,
        'domain'          => 'acme.com',
        'default_role'    => $role->slug,
        'created_by'      => $owner->id,
    ]);

    actingAs($owner)
        ->delete(route('roles.destroy', ['organization' => $organization->slug, 'role' => $role->id]))
        ->assertRedirect();

    $newcomer = googleUser('newcomer@acme.com');

    actingAs($newcomer)
        ->post(route('join.store'), ['organization_id' => $organization->id])
        ->assertRedirect($organization->dashboardUrl());

    $membership = OrganizationUser::query()->forMember($organization, $newcomer)->first();

    expect($membership)->not->toBeNull()
        ->and($membership->roleSlug())->toBe(DefaultOrganizationRoles::MEMBER);
});

test('posting an organization that does not allow the domain is refused', function (): void {
    organizationAllowing('acme.com');

    $other    = User::factory()->withOrganization()->create()->currentOrganization;
    $newcomer = googleUser('newcomer@acme.com');

    actingAs($newcomer)
        ->post(route('join.store'), ['organization_id' => $other->id])
        ->assertNotFound();

    expect(OrganizationUser::query()->forMember($other, $newcomer)->exists())->toBeFalse();
});

test('posting an organization id that does not exist is refused', function (): void {
    organizationAllowing('acme.com');

    $newcomer = googleUser('newcomer@acme.com');

    actingAs($newcomer)
        ->post(route('join.store'), ['organization_id' => 999999])
        ->assertNotFound();
});

test('an unverified google address matches nothing', function (): void {
    organizationAllowing('acme.com');

    $newcomer                    = googleUser('newcomer@acme.com');
    $newcomer->email_verified_at = null;
    $newcomer->save();

    expect(app(SelfJoinOffer::class)->for($newcomer->fresh()))->toBeEmpty();
});

test('an account without a google identity matches nothing', function (): void {
    $organization = organizationAllowing('acme.com');

    $passwordOnly = User::factory()->create([
        'email'                   => 'newcomer@acme.com',
        'google_id'               => null,
        'current_organization_id' => null,
    ]);

    expect(app(SelfJoinOffer::class)->for($passwordOnly))->toBeEmpty();

    actingAs($passwordOnly)
        ->post(route('join.store'), ['organization_id' => $organization->id])
        ->assertNotFound();
});

test('an existing active member is offered nothing and is left unchanged', function (): void {
    $organization = organizationAllowing('acme.com');

    $member = googleUser('member@acme.com');
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    expect(app(SelfJoinOffer::class)->for($member))->toBeEmpty();

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();

    expect($membership->roleSlug())->toBe(DefaultOrganizationRoles::MANAGER);
});

test('a deactivated member is offered nothing and does not regain access', function (): void {
    $organization = organizationAllowing('acme.com');

    $former = googleUser('former@acme.com');
    $organization->users()->attach($former, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $membership = OrganizationUser::query()->forMember($organization, $former)->first();
    $membership->deactivate();

    expect(app(SelfJoinOffer::class)->for($former))->toBeEmpty();

    actingAs($former)
        ->post(route('join.store'), ['organization_id' => $organization->id])
        ->assertNotFound();

    expect($membership->fresh()->isDeactivated())->toBeTrue();
});

test('an organization with a pending invitation for this address is not offered', function (): void {
    $organization = organizationAllowing('acme.com');

    $invitee = googleUser('invitee@acme.com');

    OrganizationInvitation::forceCreate([
        'organization_id' => $organization->id,
        'email'           => 'invitee@acme.com',
        'role'            => DefaultOrganizationRoles::MANAGER,
        'invited_by'      => $organization->users()->first()->id,
        'token'           => OrganizationInvitation::generateToken(),
        'expires_at'      => now()->addDays(7),
    ]);

    expect(app(SelfJoinOffer::class)->for($invitee))->toBeEmpty();
});

test('an expired invitation does not hide the organization from the offer', function (): void {
    $organization = organizationAllowing('acme.com');

    $invitee = googleUser('invitee@acme.com');

    OrganizationInvitation::forceCreate([
        'organization_id' => $organization->id,
        'email'           => 'invitee@acme.com',
        'role'            => DefaultOrganizationRoles::MANAGER,
        'invited_by'      => $organization->users()->first()->id,
        'token'           => OrganizationInvitation::generateToken(),
        'expires_at'      => now()->subDay(),
    ]);

    expect(app(SelfJoinOffer::class)->for($invitee))->toHaveCount(1);
});

test('a subdomain does not match its parent', function (): void {
    organizationAllowing('acme.com');

    $newcomer = googleUser('newcomer@mail.acme.com');

    expect(app(SelfJoinOffer::class)->for($newcomer))->toBeEmpty();
});

test('a different domain matches nothing', function (): void {
    organizationAllowing('acme.com');

    $outsider = googleUser('outsider@other.com');

    expect(app(SelfJoinOffer::class)->for($outsider))->toBeEmpty();
});

test('the domain match ignores casing', function (): void {
    organizationAllowing('acme.com');

    $newcomer = googleUser('Newcomer@ACME.com');

    expect(app(SelfJoinOffer::class)->for($newcomer))->toHaveCount(1);
});

test('an empty offer redirects home instead of rendering a page', function (): void {
    organizationAllowing('acme.com');

    $outsider = googleUser('outsider@other.com');

    actingAs($outsider)
        ->get(route('join.create'))
        ->assertRedirect(route('home'));
});

test('two organizations allowing the same domain are both offered and only the chosen one is joined', function (): void {
    $first  = organizationAllowing('acme.com');
    $second = organizationAllowing('acme.com');

    $newcomer = googleUser('newcomer@acme.com');

    expect(app(SelfJoinOffer::class)->for($newcomer))->toHaveCount(2);

    actingAs($newcomer)
        ->post(route('join.store'), ['organization_id' => $second->id])
        ->assertRedirect($second->dashboardUrl());

    expect(OrganizationUser::query()->forMember($second, $newcomer)->exists())->toBeTrue()
        ->and(OrganizationUser::query()->forMember($first, $newcomer)->exists())->toBeFalse();
});

test('an organization that allows no domain at all offers nothing', function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;

    $newcomer = googleUser('newcomer@acme.com');

    expect(app(SelfJoinOffer::class)->for($newcomer))->toBeEmpty();

    actingAs($newcomer)
        ->post(route('join.store'), ['organization_id' => $organization->id])
        ->assertNotFound();
});

test('joining twice does not create a second membership', function (): void {
    $organization = organizationAllowing('acme.com');
    $newcomer     = googleUser('newcomer@acme.com');

    actingAs($newcomer)->post(route('join.store'), ['organization_id' => $organization->id]);

    actingAs($newcomer)
        ->post(route('join.store'), ['organization_id' => $organization->id])
        ->assertNotFound();

    expect(OrganizationUser::query()->forMember($organization, $newcomer)->count())->toBe(1);
});

test('the join routes require an authenticated, verified account', function (): void {
    $this->get(route('join.create'))->assertRedirect(route('login'));
    $this->post(route('join.store'), ['organization_id' => 1])->assertRedirect(route('login'));
});

function fakeGoogleSignIn(string $email, bool $verified = true): void
{
    $googleUser         = new SocialiteUser();
    $googleUser->id     = (string) fake()->randomNumber(9, true);
    $googleUser->name   = 'Newcomer';
    $googleUser->email  = $email;
    $googleUser->avatar = 'https://example.com/avatar.png';
    $googleUser->user   = ['email_verified' => $verified];

    $provider = Mockery::mock(AbstractProvider::class);
    $provider->shouldReceive('user')->andReturn($googleUser);

    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
}

test('signing in with google lands on the offer when the domain matches', function (): void {
    organizationAllowing('acme.com');

    fakeGoogleSignIn('newcomer@acme.com');

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('join.create'));
});

test('signing in with google skips the offer when nothing matches', function (): void {
    organizationAllowing('acme.com');

    fakeGoogleSignIn('outsider@other.com');

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('home'));
});

test('a pending invitation takes precedence over the offer', function (): void {
    $organization = organizationAllowing('acme.com');

    $invitation = OrganizationInvitation::forceCreate([
        'organization_id' => $organization->id,
        'email'           => 'invitee@acme.com',
        'role'            => DefaultOrganizationRoles::MANAGER,
        'invited_by'      => $organization->users()->first()->id,
        'token'           => OrganizationInvitation::generateToken(),
        'expires_at'      => now()->addDays(7),
    ]);

    session(['pending_invitation_token' => $invitation->token]);

    fakeGoogleSignIn('invitee@acme.com');

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('home'));

    $invitee    = User::query()->where('email', 'invitee@acme.com')->first();
    $membership = OrganizationUser::query()->forMember($organization, $invitee)->get();

    expect($membership)->toHaveCount(1)
        ->and($membership->first()->roleSlug())->toBe(DefaultOrganizationRoles::MANAGER)
        ->and($invitation->fresh()->isAccepted())->toBeTrue();
});

test('an unverified google address is not offered anything at sign-in', function (): void {
    organizationAllowing('acme.com');

    fakeGoogleSignIn('newcomer@acme.com', verified: false);

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('login'));
});

test('a domain can admit people as something other than a developer', function (): void {
    $organization = organizationAllowing('acme.com', DefaultOrganizationRoles::MANAGER);
    $newcomer     = googleUser('newcomer@acme.com');

    actingAs($newcomer)
        ->post(route('join.store'), ['organization_id' => $organization->id])
        ->assertRedirect($organization->dashboardUrl());

    $membership = OrganizationUser::query()->forMember($organization, $newcomer)->first();

    expect($membership->roleSlug())->toBe(DefaultOrganizationRoles::MANAGER);
});

test('a domain can admit people into a custom role the organization created', function (): void {
    $organization = organizationAllowing('acme.com');

    $slug = $organization->run(function () {
        $role = Role::create(['name' => 'Contractor', 'slug' => Role::generateUniqueSlug('Contractor')]);
        $role->rolePermissions()->create(['permission' => OrganizationPermission::ManageProjects]);

        return $role->slug;
    });

    $organization->allowedDomains()->update(['default_role' => $slug]);

    $newcomer = googleUser('newcomer@acme.com');

    actingAs($newcomer)->post(route('join.store'), ['organization_id' => $organization->id]);

    $membership = OrganizationUser::query()->forMember($organization, $newcomer)->first();

    expect($membership->roleSlug())->toBe($slug)
        ->and($newcomer->fresh()->hasOrganizationPermission($organization, OrganizationPermission::ManageProjects))
        ->toBeTrue();
});

test('joining grants exactly the domain role\'s permissions', function (): void {
    $organization = organizationAllowing('acme.com', DefaultOrganizationRoles::MANAGER);
    $newcomer     = googleUser('newcomer@acme.com');

    actingAs($newcomer)->post(route('join.store'), ['organization_id' => $organization->id]);

    $managerPermissions = DefaultOrganizationRoles::definitions()[DefaultOrganizationRoles::MANAGER]['permissions'];

    foreach (OrganizationPermission::cases() as $permission) {
        expect($newcomer->fresh()->hasOrganizationPermission($organization, $permission))
            ->toBe(in_array($permission, $managerPermissions, true));
    }
});

test('the role comes from the stored domain, never from the request', function (): void {
    $organization = organizationAllowing('acme.com', DefaultOrganizationRoles::MEMBER);
    $newcomer     = googleUser('newcomer@acme.com');

    actingAs($newcomer)->post(route('join.store'), [
        'organization_id'  => $organization->id,
        'role'             => DefaultOrganizationRoles::OWNER,
        'default_role'     => DefaultOrganizationRoles::OWNER,
        'custom_role_name' => 'Sneaky',
        'permissions'      => [OrganizationPermission::ManageOrganization->value],
    ]);

    $membership = OrganizationUser::query()->forMember($organization, $newcomer)->first();

    expect($membership->roleSlug())->toBe(DefaultOrganizationRoles::MEMBER)
        ->and($newcomer->fresh()->hasOrganizationPermission($organization, OrganizationPermission::ManageOrganization))
        ->toBeFalse();
});

test('the join endpoint is rate limited', function (): void {
    organizationAllowing('acme.com');

    $newcomer = googleUser('newcomer@acme.com');

    $lastStatus = null;

    for ($attempt = 0; $attempt < 12; $attempt++) {
        $lastStatus = actingAs($newcomer)
            ->post(route('join.store'), ['organization_id' => 999999])
            ->getStatusCode();
    }

    expect($lastStatus)->toBe(429);
});

test('declining the offer records nothing, so it is still there next time', function (): void {
    $organization = organizationAllowing('acme.com');
    $newcomer     = googleUser('newcomer@acme.com');

    actingAs($newcomer)->get(route('join.create'))->assertOk();

    expect(OrganizationUser::query()->forMember($organization, $newcomer)->exists())->toBeFalse();

    actingAs($newcomer)
        ->get(route('join.create'))
        ->assertOk()
        ->assertInertia(fn($page) => $page->has('organizations', 1));
});

test('the offer is derived fresh, so a domain added after sign-in still counts', function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;
    $newcomer     = googleUser('newcomer@acme.com');

    actingAs($newcomer)->get(route('join.create'))->assertRedirect(route('home'));

    OrganizationAllowedDomain::factory()->create([
        'organization_id' => $organization->id,
        'domain'          => 'acme.com',
        'default_role'    => DefaultOrganizationRoles::MEMBER,
    ]);

    actingAs($newcomer)
        ->get(route('join.create'))
        ->assertOk()
        ->assertInertia(fn($page) => $page->has('organizations', 1));
});

test('a join submitted from an offer rendered before the domain was removed is refused', function (): void {
    $organization = organizationAllowing('acme.com');
    $newcomer     = googleUser('newcomer@acme.com');

    actingAs($newcomer)
        ->get(route('join.create'))
        ->assertOk()
        ->assertInertia(fn($page) => $page->has('organizations', 1));

    $organization->allowedDomains()->delete();

    actingAs($newcomer)
        ->post(route('join.store'), ['organization_id' => $organization->id])
        ->assertNotFound();

    expect(OrganizationUser::query()->forMember($organization, $newcomer)->exists())->toBeFalse()
        ->and($newcomer->fresh()->current_organization_id)->toBeNull();
});

test('removing one organization domain does not block joining another that still allows it', function (): void {
    $removed = organizationAllowing('acme.com');
    $kept    = organizationAllowing('acme.com');

    $newcomer = googleUser('newcomer@acme.com');

    $removed->allowedDomains()->delete();

    actingAs($newcomer)
        ->post(route('join.store'), ['organization_id' => $kept->id])
        ->assertRedirect($kept->dashboardUrl());

    expect(OrganizationUser::query()->forMember($kept, $newcomer)->exists())->toBeTrue()
        ->and(OrganizationUser::query()->forMember($removed, $newcomer)->exists())->toBeFalse();
});

test('a removed domain drops the organization out of the offer', function (): void {
    $organization = organizationAllowing('acme.com');
    $newcomer     = googleUser('newcomer@acme.com');

    expect(app(SelfJoinOffer::class)->for($newcomer))->toHaveCount(1);

    $organization->allowedDomains()->delete();

    expect(app(SelfJoinOffer::class)->for($newcomer))->toBeEmpty();

    actingAs($newcomer)->get(route('join.create'))->assertRedirect(route('home'));
});

test('removing a domain leaves the people who already joined through it as members', function (): void {
    $organization = organizationAllowing('acme.com', DefaultOrganizationRoles::MANAGER);
    $newcomer     = googleUser('newcomer@acme.com');

    actingAs($newcomer)
        ->post(route('join.store'), ['organization_id' => $organization->id])
        ->assertRedirect($organization->dashboardUrl());

    $organization->allowedDomains()->delete();

    $membership = OrganizationUser::query()->forMember($organization, $newcomer)->first();

    expect($membership)->not->toBeNull()
        ->and($membership->roleSlug())->toBe(DefaultOrganizationRoles::MANAGER)
        ->and($membership->isDeactivated())->toBeFalse();
});
