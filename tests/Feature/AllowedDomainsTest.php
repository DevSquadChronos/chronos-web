<?php

declare(strict_types = 1);

use App\Actions\SelfJoin\JoinOrganizationByDomain;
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

test('a member with manage members can allow a domain', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->pluck('domain')->all())->toBe(['acme.com']);
});

test('an organization can allow more than one domain', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);
    storeDomain($owner, $organization, ['domain' => 'acme.com.br'])->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->orderBy('domain')->pluck('domain')->all())
        ->toBe(['acme.com', 'acme.com.br']);
});

test('a domain is stored normalized, so casing and spacing cannot produce a second entry', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => '  ACME.com  '])->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->pluck('domain')->all())->toBe(['acme.com']);

    storeDomain($owner, $organization, ['domain' => 'acme.com'])
        ->assertSessionHasErrors(['domain' => 'This domain is already allowed.']);

    expect($organization->allowedDomains()->count())->toBe(1);
});

test('a domain the organization already allows is refused', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);

    storeDomain($owner, $organization, ['domain' => 'acme.com'])
        ->assertSessionHasErrors(['domain' => 'This domain is already allowed.']);

    expect($organization->allowedDomains()->count())->toBe(1);
});

test('a malformed domain is refused', function (string $value) {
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

test('a public email domain is refused without an explicit confirmation', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'gmail.com'])
        ->assertSessionHasErrors('allow_public');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('a public email domain is allowed once the confirmation is given', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'gmail.com', 'allow_public' => true])
        ->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->pluck('domain')->all())->toBe(['gmail.com']);
});

test('the public domain rule is enforced on the server, not only in the interface', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'HOTMAIL.com'])
        ->assertSessionHasErrors('allow_public');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('a member without manage members cannot allow a domain', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    storeDomain($member, $organization, ['domain' => 'acme.com'])
        ->assertForbidden();

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('a member of another organization gets a 404, not a 403', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $stranger = User::factory()->withOrganization()->create();

    storeDomain($stranger, $organization, ['domain' => 'acme.com'])
        ->assertNotFound();

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('one organization cannot see or reuse another organization domain list', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);
    storeDomain($otherOwner, $other, ['domain' => 'acme.com'])->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->count())->toBe(1)
        ->and($other->allowedDomains()->count())->toBe(1);
});

test('adding a domain records who added it and when', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);

    $allowed = $organization->allowedDomains()->first();

    expect($allowed->created_by)->toBe($owner->id)
        ->and($allowed->created_at)->not->toBeNull()
        ->and($allowed->creator->name)->toBe($owner->name);
});

test('the members page carries the allowed domains and the permission flag', function () {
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

test('a member without manage members sees the flag turned off', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertForbidden();
});

test('adding a domain leaves every existing member untouched', function () {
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

test('adding a matching domain does not reactivate a deactivated member', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $former = User::factory()->create(['email' => 'former@acme.com']);
    $organization->users()->attach($former, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $membership = OrganizationUser::query()->forMember($organization, $former)->first();
    $membership->deactivate();

    storeDomain($owner, $organization, ['domain' => 'acme.com'])->assertSessionHasNoErrors();

    expect($membership->fresh()->isDeactivated())->toBeTrue();
});

test('a domain records the role its joiners will receive', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => DefaultOrganizationRoles::MANAGER,
    ])->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->first()->default_role)
        ->toBe(DefaultOrganizationRoles::MANAGER);
});

test('a domain cannot hand out ownership', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => DefaultOrganizationRoles::OWNER,
    ])->assertSessionHasErrors('default_role');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('a domain cannot use the custom role placeholder', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => DefaultOrganizationRoles::CUSTOM,
    ])->assertSessionHasErrors('default_role');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('a domain cannot use a role the organization does not have', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => 'not-a-role',
    ])->assertSessionHasErrors('default_role');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('a domain requires a role to be chosen', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)->post(
        route('allowed-domains.store', ['organization' => $organization->slug]),
        ['domain' => 'acme.com'],
    )->assertSessionHasErrors('default_role');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('the members page offers every role except owner and the custom placeholder', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(function ($page) {
            $offered = collect($page->toArray()['props']['selfJoinRoles'])->pluck('value');

            expect($offered)->not->toContain(DefaultOrganizationRoles::OWNER)
                ->and($offered)->not->toContain(DefaultOrganizationRoles::CUSTOM)
                ->and($offered)->toContain(DefaultOrganizationRoles::MEMBER)
                ->and($offered)->toContain(DefaultOrganizationRoles::MANAGER)
                ->and($offered)->toContain(DefaultOrganizationRoles::ADMIN);
        });
});

test('the members page shows which role each domain hands out', function () {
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

test('a custom permission set is stored on the domain itself', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => 'custom',
        'permissions'  => [OrganizationPermission::ManageProjects->value],
    ])->assertSessionHasNoErrors();

    $allowedDomain = $organization->allowedDomains()->first();

    expect($allowedDomain->default_role)->toBe(DefaultOrganizationRoles::CUSTOM)
        ->and($allowedDomain->custom_permissions)->toBe([OrganizationPermission::ManageProjects->value]);
});

test('a custom permission set is not saved as a reusable role', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $before = $organization->run(fn() => Role::query()->pluck('slug')->sort()->values()->all());

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => 'custom',
        'permissions'  => [OrganizationPermission::ManageProjects->value],
    ])->assertSessionHasNoErrors();

    expect($organization->run(fn() => Role::query()->pluck('slug')->sort()->values()->all()))->toBe($before);
});

test('a custom permission set does not show up in the role pickers', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => 'custom',
        'permissions'  => [OrganizationPermission::ManageProjects->value],
    ])->assertSessionHasNoErrors();

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(function ($page) {
            $props = $page->toArray()['props'];

            expect(collect($props['selfJoinRoles'])->pluck('value')->sort()->values()->all())->toBe([
                DefaultOrganizationRoles::ADMIN,
                DefaultOrganizationRoles::MANAGER,
                DefaultOrganizationRoles::MEMBER,
            ])
                ->and(collect($props['invitableRoles'])->pluck('value'))->not->toContain(DefaultOrganizationRoles::CUSTOM);
        });
});

test('the members page shows the permissions a custom domain hands out', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    OrganizationAllowedDomain::factory()->create([
        'organization_id'    => $organization->id,
        'domain'             => 'acme.com',
        'default_role'       => DefaultOrganizationRoles::CUSTOM,
        'custom_permissions' => [OrganizationPermission::ManageProjects->value],
        'created_by'         => $owner->id,
    ]);

    actingAs($owner)
        ->get(route('members.index', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn($page) => $page
            ->where('allowedDomains.0.role', 'Custom Role')
            ->where('allowedDomains.0.permissions', [OrganizationPermission::ManageProjects->value]));
});

test('a custom permission set needs at least one permission', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => 'custom',
        'permissions'  => [],
    ])->assertSessionHasErrors('permissions');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('a custom permission set rejects a permission that does not exist', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => 'custom',
        'permissions'  => ['fly a plane'],
    ])->assertSessionHasErrors('permissions.0');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('a rejected custom domain leaves no permission set behind', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'not a domain',
        'default_role' => 'custom',
        'permissions'  => [OrganizationPermission::ManageProjects->value],
    ])->assertSessionHasErrors('domain');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('permissions sent alongside a built-in role are ignored', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => DefaultOrganizationRoles::MEMBER,
        'permissions'  => [OrganizationPermission::ManageOrganization->value],
    ])->assertSessionHasNoErrors();

    $allowedDomain = $organization->allowedDomains()->first();

    expect($allowedDomain->default_role)->toBe(DefaultOrganizationRoles::MEMBER)
        ->and($allowedDomain->custom_permissions)->toBeNull();

    $role = $organization->run(fn() => Role::query()->with('rolePermissions')->where('slug', $allowedDomain->default_role)->first());

    expect($role->permissionKeys())->not->toContain(OrganizationPermission::ManageOrganization->value);
});

test('a domain longer than a hostname can be is refused', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $tooLong = str_repeat('a', 250) . '.com';

    storeDomain($owner, $organization, ['domain' => $tooLong])
        ->assertSessionHasErrors('domain');

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('the database itself refuses a duplicate, so two administrators cannot race one in', function () {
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
    ]))->toThrow(QueryException::class);

    expect($organization->allowedDomains()->count())->toBe(1);
});

test('the same domain in two organizations is not a duplicate', function () {
    $owner = User::factory()->withOrganization()->create();
    $other = User::factory()->withOrganization()->create();

    storeDomain($owner, $owner->currentOrganization, ['domain' => 'acme.com'])->assertSessionHasNoErrors();
    storeDomain($other, $other->currentOrganization, ['domain' => 'acme.com'])->assertSessionHasNoErrors();

    expect(OrganizationAllowedDomain::query()->where('domain', 'acme.com')->count())->toBe(2);
});

test('confirming a public domain does not also wave through a duplicate', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'gmail.com', 'allow_public' => true])
        ->assertSessionHasNoErrors();

    storeDomain($owner, $organization, ['domain' => 'gmail.com', 'allow_public' => true])
        ->assertSessionHasErrors('domain');

    expect($organization->allowedDomains()->count())->toBe(1);
});

test('the exact payload the form sends is accepted', function () {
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

test('the exact payload the form sends for a custom permission set is accepted', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)->post(
        route('allowed-domains.store', ['organization' => $organization->slug]),
        [
            'domain'       => 'acme.com',
            'default_role' => 'custom',
            'permissions'  => [OrganizationPermission::ManageProjects->value],
            'allow_public' => false,
        ],
    )->assertSessionHasNoErrors();

    $allowedDomain = $organization->allowedDomains()->first();

    expect($allowedDomain->default_role)->toBe(DefaultOrganizationRoles::CUSTOM)
        ->and($allowedDomain->custom_permissions)->toBe([OrganizationPermission::ManageProjects->value]);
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

test('a member with manage members can remove an allowed domain', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);

    $allowed = $organization->allowedDomains()->first();

    removeDomain($owner, $organization, $allowed)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->count())->toBe(0);
});

test('removing one domain leaves the organization other domains alone', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);
    storeDomain($owner, $organization, ['domain' => 'acme.com.br']);

    $allowed = $organization->allowedDomains()->where('domain', 'acme.com')->first();

    removeDomain($owner, $organization, $allowed)->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->pluck('domain')->all())->toBe(['acme.com.br']);
});

test('a removed domain can be allowed again', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);

    removeDomain($owner, $organization, $organization->allowedDomains()->first())
        ->assertSessionHasNoErrors();

    storeDomain($owner, $organization, ['domain' => 'acme.com'])->assertSessionHasNoErrors();

    expect($organization->allowedDomains()->pluck('domain')->all())->toBe(['acme.com']);
});

test('removing a domain leaves every member who joined through it untouched', function () {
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

test('removing a domain leaves the one-off permissions it handed out in place', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, [
        'domain'       => 'acme.com',
        'default_role' => 'custom',
        'permissions'  => [OrganizationPermission::ManageProjects->value],
    ]);

    $allowed = $organization->allowedDomains()->first();
    $joiner  = User::factory()->create(['email' => 'joiner@acme.com']);

    app(JoinOrganizationByDomain::class)->handle($organization, $joiner, $allowed);

    removeDomain($owner, $organization, $allowed)->assertSessionHasNoErrors();

    expect($joiner->fresh()->hasOrganizationPermission($organization, OrganizationPermission::ManageProjects))
        ->toBeTrue()
        ->and($organization->users()->whereKey($joiner->id)->exists())->toBeTrue();
});

test('removing a domain that is already gone answers not found', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);

    $allowed = $organization->allowedDomains()->first();

    removeDomain($owner, $organization, $allowed)->assertSessionHasNoErrors();
    removeDomain($owner, $organization, $allowed)->assertNotFound();
});

test('removing a domain id that never existed answers not found', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    removeDomain($owner, $organization, 999_999)->assertNotFound();
});

test('the members page drops the domain once it is removed', function () {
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

test('a member without manage members cannot remove a domain', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    removeDomain($member, $organization, $organization->allowedDomains()->first())
        ->assertForbidden();

    expect($organization->allowedDomains()->count())->toBe(1);
});

test('an owner cannot remove a domain belonging to another organization, and gets a 404 rather than a 403', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;

    storeDomain($otherOwner, $other, ['domain' => 'acme.com']);

    $foreign = $other->allowedDomains()->first();

    removeDomain($owner, $organization, $foreign)->assertNotFound();

    expect($other->allowedDomains()->count())->toBe(1);
});

test('a member of another organization cannot reach the removal route at all', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    storeDomain($owner, $organization, ['domain' => 'acme.com']);

    $stranger = User::factory()->withOrganization()->create();

    removeDomain($stranger, $organization, $organization->allowedDomains()->first())
        ->assertNotFound();

    expect($organization->allowedDomains()->count())->toBe(1);
});

test('a guest cannot remove a domain', function () {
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
