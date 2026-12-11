<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationAllowedDomain;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\QueryException;

use function Pest\Laravel\actingAs;

function storeDomain(User $actor, Organization $organization, array $payload)
{
    return actingAs($actor)->post(
        route('allowed-domains.store', ['organization' => $organization->slug]),
        [...['default_role' => DefaultOrganizationRoles::MEMBER], ...$payload],
    );
}

test('a member with manage members can allow a domain', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->pluck('domain')->all())->toBe(['acme.com']);
});

test('an organization can allow more than one domain', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);
    storeDomain($owner, $organization, ['domain' => 'acme.com.br'])->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->orderBy('domain')->pluck('domain')->all())
        ->toBe(['acme.com', 'acme.com.br']);
});

test('a domain is stored normalized, so casing and spacing cannot produce a second entry', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => '  ACME.com  '])->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->pluck('domain')->all())->toBe(['acme.com']);

    storeDomain($owner, $organization, ['domain' => 'acme.com'])
        ->assertSessionHasErrors(['domain' => 'This domain is already allowed.']);

    expect($organization->allowedDomains()->count())->toBe(1);
});

test('a domain the organization already allows is refused', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);

    storeDomain($owner, $organization, ['domain' => 'acme.com'])
        ->assertSessionHasErrors(['domain' => 'This domain is already allowed.']);

    expect($organization->allowedDomains()->count())->toBe(1);
});

test('a malformed domain is refused', function (string $value): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => $value])
        ->assertSessionHasErrors([
            'domain' => 'Enter a domain name on its own, such as acme.com — no scheme, no email address, no spaces.',
        ]);

    expect($organization->allowedDomains()->count())->toBe(0);
})->with([
    'no dot'        => 'acme',
    'spaces'        => 'not a domain',
    'scheme'        => 'http://acme.com',
    'email address' => 'user@acme.com',
    'leading dash'  => '-acme.com',
    'trailing dot'  => 'acme.com.',
    'empty label'   => 'acme..com',
    'underscore'    => 'ac_me.com',
]);

test('a public email domain is refused without an explicit confirmation', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'gmail.com'])
        ->assertSessionHasErrors('allow_public');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('a public email domain is allowed once the confirmation is given', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'gmail.com', 'allow_public' => true])
        ->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->pluck('domain')->all())->toBe(['gmail.com']);
});

test('the public domain rule is enforced on the server, not only in the interface', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'HOTMAIL.com'])
        ->assertSessionHasErrors('allow_public');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('a member without manage members cannot allow a domain', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    storeDomain($member, $organization, ['domain' => 'acme.com'])
        ->assertForbidden();

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('a member of another organization gets a 404, not a 403', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $stranger = User::factory()->withOrganization()->create();

    storeDomain($stranger, $organization, ['domain' => 'acme.com'])
        ->assertNotFound();

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('one organization cannot see or reuse another organization domain list', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);
    storeDomain($otherOwner, $other, ['domain' => 'acme.com'])->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->count())->toBe(1)
        ->and($other->allowedDomains()->count())->toBe(1);
});

test('adding a domain records who added it and when', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);

    $allowed = $organization->allowedDomains()->first();

    expect($allowed->created_by)->toBe($owner->id)
        ->and($allowed->created_at)->not->toBeNull()
        ->and($allowed->creator->name)->toBe($owner->name);
});

test('the members page carries the allowed domains and the permission flag', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    OrganizationAllowedDomain::factory()->create([
        'organization_id' => $organization->id,
        'domain'          => 'acme.com',
        'default_role'    => DefaultOrganizationRoles::MANAGER,
        'created_by'      => $owner->id,
    ]);

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn($page) => $page
            ->where('canManageAllowedDomains', true)
            ->has('allowedDomains', 1)
            ->where('allowedDomains.0.domain', 'acme.com')
            ->where('allowedDomains.0.createdBy', $owner->name));
});

test('a member without manage members sees the flag turned off', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('adding a domain leaves every existing member untouched', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['email' => 'manager@acme.com']);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $developer = User::factory()->create(['email' => 'dev@acme.com']);
    $organization->users()->attach($developer, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $before = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->orderBy('user_id')
        ->get(['user_id', 'role_id', 'deactivated_at'])
        ->toArray();

    storeDomain($owner, $organization, ['domain' => 'acme.com'])->assertSessionHasNoErrors();

    $after = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->orderBy('user_id')
        ->get(['user_id', 'role_id', 'deactivated_at'])
        ->toArray();

    expect($after)->toBe($before);
});

test('adding a matching domain does not reactivate a deactivated member', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $former = User::factory()->create(['email' => 'former@acme.com']);
    $organization->users()->attach($former, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $membership = OrganizationUser::query()->forMember($organization, $former)->first();
    $membership->deactivate();

    storeDomain($owner, $organization, ['domain' => 'acme.com'])->assertSessionHasNoErrors();

    expect($membership->fresh()->isDeactivated())->toBeTrue();
});

test('a domain records the role its joiners will receive', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => DefaultOrganizationRoles::MANAGER,
    ])->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->first()->default_role)
        ->toBe(DefaultOrganizationRoles::MANAGER);
});

test('a domain cannot hand out ownership', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => DefaultOrganizationRoles::OWNER,
    ])->assertSessionHasErrors('default_role');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('the custom placeholder is not a valid default role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => 'custom',
        'permissions'  => [OrganizationPermission::ManageMembers->value],
    ])->assertSessionHasErrors('default_role');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('a domain cannot use a role the organization does not have', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => 'not-a-role',
    ])->assertSessionHasErrors('default_role');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('a domain requires a role to be chosen', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)->post(
        route('allowed-domains.store', ['organization' => $organization->slug]),
        ['domain' => 'acme.com'],
    )->assertSessionHasErrors('default_role');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('the members page offers every role except owner', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(function ($page): void {
            $offered = collect($page->toArray()['props']['selfJoinRoles'])->pluck('value');

            expect($offered)->not->toContain(DefaultOrganizationRoles::OWNER)
                ->and($offered)->toContain(DefaultOrganizationRoles::MEMBER)
                ->and($offered)->toContain(DefaultOrganizationRoles::MANAGER)
                ->and($offered)->toContain(DefaultOrganizationRoles::ADMIN);
        });
});

test('the members page shows which role each domain hands out', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    OrganizationAllowedDomain::factory()->create([
        'organization_id' => $organization->id,
        'domain'          => 'acme.com',
        'default_role'    => DefaultOrganizationRoles::MANAGER,
        'created_by'      => $owner->id,
    ]);

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn($page) => $page->where('allowedDomains.0.role', 'Product Manager'));
});

test('permissions sent alongside a built-in role are ignored', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => DefaultOrganizationRoles::MEMBER,
        'permissions'  => [OrganizationPermission::ManageOrganization->value],
    ])->assertSessionHasNoErrors();

    $allowedDomain = $organization->allowedDomains()->first();

    expect($allowedDomain->default_role)->toBe(DefaultOrganizationRoles::MEMBER);

    $role = $organization->run(fn() => Role::query()->with('rolePermissions')->where('slug', $allowedDomain->default_role)->first());

    expect($role->permissionKeys())->not->toContain(OrganizationPermission::ManageOrganization->value);
});

test('a domain longer than a hostname can be is refused', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $tooLong = str_repeat('a', 250) . '.com';

    storeDomain($owner, $organization, ['domain' => $tooLong])
        ->assertSessionHasErrors('domain');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('the database itself refuses a duplicate, so two administrators cannot race one in', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    OrganizationAllowedDomain::query()->forceCreate([
        'organization_id' => $organization->id,
        'domain'          => 'acme.com',
        'default_role'    => DefaultOrganizationRoles::MEMBER,
        'created_by'      => $owner->id,
    ]);

    expect(fn() => OrganizationAllowedDomain::query()->forceCreate([
        'organization_id' => $organization->id,
        'domain'          => 'acme.com',
        'default_role'    => DefaultOrganizationRoles::MEMBER,
        'created_by'      => $owner->id,
    ]))->toThrow(QueryException::class)
        ->and($organization->allowedDomains()->count())->toBe(1);
});

test('the same domain in two organizations is not a duplicate', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $other = User::factory()->withOrganization()->create();

    storeDomain($owner, $owner->currentOrganization, ['domain' => 'acme.com'])->assertSessionHasNoErrors();
    storeDomain($other, $other->currentOrganization, ['domain' => 'acme.com'])->assertSessionHasNoErrors();

    expect(OrganizationAllowedDomain::query()->where('domain', 'acme.com')->count())->toBe(2);
});

test('confirming a public domain does not also wave through a duplicate', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'gmail.com', 'allow_public' => true])
        ->assertSessionHasNoErrors();

    storeDomain($owner, $organization, ['domain' => 'gmail.com', 'allow_public' => true])
        ->assertSessionHasErrors('domain');

    expect($organization->allowedDomains()->count())->toBe(1);
});

test('the exact payload the form sends is accepted', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)->post(
        route('allowed-domains.store', ['organization' => $organization->slug]),
        [
            'domain'       => 'acme.com',
            'default_role' => DefaultOrganizationRoles::MEMBER,
            'permissions'  => [],
            'allow_public' => false,
        ],
    )->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->pluck('domain')->all())->toBe(['acme.com']);
});

function removeDomain(User $actor, Organization $organization, OrganizationAllowedDomain | int $allowedDomain)
{
    return actingAs($actor)->delete(
        route('allowed-domains.destroy', [
            'organization'  => $organization->slug,
            'allowedDomain' => $allowedDomain instanceof OrganizationAllowedDomain
                ? $allowedDomain->id
                : $allowedDomain,
        ]),
    );
}

test('a member with manage members can remove an allowed domain', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);

    $allowed = $organization->allowedDomains()->first();

    removeDomain($owner, $organization, $allowed)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('removing one domain leaves the organization other domains alone', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);
    storeDomain($owner, $organization, ['domain' => 'acme.com.br']);

    $allowed = $organization->allowedDomains()->where('domain', 'acme.com')->first();

    removeDomain($owner, $organization, $allowed)->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->pluck('domain')->all())->toBe(['acme.com.br']);
});

test('a removed domain can be allowed again', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);

    removeDomain($owner, $organization, $organization->allowedDomains()->first())
        ->assertSessionHasNoErrors();

    storeDomain($owner, $organization, ['domain' => 'acme.com'])->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->pluck('domain')->all())->toBe(['acme.com']);
});

test('removing a domain leaves every member who joined through it untouched', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => DefaultOrganizationRoles::MANAGER,
    ]);

    $joiner = User::factory()->create(['email' => 'joiner@acme.com']);
    $organization->users()->attach($joiner, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $before = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->orderBy('user_id')
        ->get(['user_id', 'role_id', 'deactivated_at'])
        ->toArray();

    removeDomain($owner, $organization, $organization->allowedDomains()->first())
        ->assertSessionHasNoErrors();

    $after = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->orderBy('user_id')
        ->get(['user_id', 'role_id', 'deactivated_at'])
        ->toArray();

    expect($after)->toBe($before)
        ->and($organization->users()->whereKey($joiner->id)->exists())->toBeTrue();
});

test('removing a domain that is already gone answers not found', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);

    $allowed = $organization->allowedDomains()->first();

    removeDomain($owner, $organization, $allowed)->assertSessionHasNoErrors();
    removeDomain($owner, $organization, $allowed)->assertNotFound();
});

test('removing a domain id that never existed answers not found', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    removeDomain($owner, $organization, 999_999)->assertNotFound();
});

test('the members page drops the domain once it is removed', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);

    removeDomain($owner, $organization, $organization->allowedDomains()->first())
        ->assertSessionHasNoErrors();

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn($page) => $page->has('allowedDomains', 0));
});

test('a member without manage members cannot remove a domain', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    removeDomain($member, $organization, $organization->allowedDomains()->first())
        ->assertForbidden();

    expect($organization->allowedDomains()->count())->toBe(1);
});

test('an owner cannot remove a domain belonging to another organization, and gets a 404 rather than a 403', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;

    storeDomain($otherOwner, $other, ['domain' => 'acme.com']);

    $foreign = $other->allowedDomains()->first();

    removeDomain($owner, $organization, $foreign)->assertNotFound();

    expect($other->allowedDomains()->count())->toBe(1);
});

test('a member of another organization cannot reach the removal route at all', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);

    $stranger = User::factory()->withOrganization()->create();

    removeDomain($stranger, $organization, $organization->allowedDomains()->first())
        ->assertNotFound();

    expect($organization->allowedDomains()->count())->toBe(1);
});

test('a guest cannot remove a domain', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $allowed = OrganizationAllowedDomain::factory()->create([
        'organization_id' => $organization->id,
        'domain'          => 'acme.com',
    ]);

    $this->delete(route('allowed-domains.destroy', [
        'organization'  => $organization->slug,
        'allowedDomain' => $allowed->id,
    ]))->assertRedirect(route('login'));

    expect($organization->allowedDomains()->count())->toBe(1);
});

test('a manager cannot let members join as a workspace admin', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    storeDomain($manager, $organization, [
        'domain'       => 'acme.com',
        'default_role' => DefaultOrganizationRoles::ADMIN,
    ])->assertSessionHasErrors(['default_role' => 'You cannot let members join with permissions you do not have.']);

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('a member can let others join with a role within their own permissions', function (string $actorRole, Closure $defaultRole): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $actor = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($actor, ['role_id' => $organization->roleIdFor($actorRole)]);

    $slug = $defaultRole($organization);

    storeDomain($actor, $organization, [
        'domain'       => 'acme.com',
        'default_role' => $slug,
    ])->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->sole()->default_role)->toBe($slug);
})->with([
    'workspace admin hands out workspace admin' => [
        DefaultOrganizationRoles::ADMIN,
        fn(Organization $organization) => DefaultOrganizationRoles::ADMIN,
    ],
    'manager hands out a custom role within the manager permissions' => [
        DefaultOrganizationRoles::MANAGER,
        fn(Organization $organization) => $organization->run(
            fn() => Role::factory()->withPermissions(OrganizationPermission::ManageMembers)->create()->slug
        ),
    ],
]);
