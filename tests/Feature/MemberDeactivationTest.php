<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\PlatformSetting;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use App\Support\McpToken;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use OwenIt\Auditing\Models\Audit;

use function Pest\Laravel\actingAs;

test('deactivating a membership stamps the moment it happened', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();

    expect($membership->isDeactivated())->toBeFalse();

    $membership->deactivate();

    expect($membership->isDeactivated())->toBeTrue()
        ->and($membership->deactivated_at)->not->toBeNull();
});

test('reactivating a membership clears the deactivation', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();
    $membership->deactivate();

    $membership->reactivate();

    expect($membership->isDeactivated())->toBeFalse()
        ->and($membership->deactivated_at)->toBeNull();
});

test('deactivating an already deactivated membership does not move the timestamp', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();
    $membership->deactivate();
    $first = $membership->deactivated_at;

    $this->travel(1)->hours();

    $membership->deactivate();

    expect($membership->deactivated_at->equalTo($first))->toBeTrue();
});

test('reactivating an already active membership changes nothing', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();

    $membership->reactivate();

    expect($membership->isDeactivated())->toBeFalse()
        ->and($membership->deactivated_at)->toBeNull();
});

test('deactivating a membership leaves the role untouched', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();

    $membership->deactivate();
    $membership->refresh();

    expect($membership->roleSlug())->toBe(DefaultOrganizationRoles::MANAGER);
});

test('the membership scopes separate active from deactivated', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $active = User::factory()->create();
    $organization->users()->attach($active, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $inactive = User::factory()->create();
    $organization->users()->attach($inactive, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $inactive)->first()->deactivate();

    $activeIds = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->active()
        ->pluck('user_id');

    $deactivatedIds = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->deactivated()
        ->pluck('user_id');

    expect($activeIds)->toContain($owner->id, $active->id)->not->toContain($inactive->id)
        ->and($deactivatedIds)->toContain($inactive->id)->not->toContain($active->id);
});

test('an owner with Deactivate members can deactivate a member', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();

    expect($membership->isDeactivated())->toBeTrue();
});

test('deactivating a member revokes their mcp token for that organization only', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->withOrganization()->create();
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $otherOrganization = $member->currentOrganization;

    $member->createToken(McpToken::NAME, [McpToken::abilityFor($organization)]);
    $otherOrganizationToken = $member->createToken(McpToken::NAME, [McpToken::abilityFor($otherOrganization)])->accessToken;
    $desktopToken           = $member->createToken('chronos-app')->accessToken;

    actingAs($owner)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    actingAs($owner)
        ->post(route('members.reactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertSessionHasNoErrors();

    expect($member->tokens()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$otherOrganizationToken->id, $desktopToken->id])->sort()->values()->all());
});

test('a member without Deactivate members cannot deactivate anyone', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $actor = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($actor, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $target = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($target, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($actor)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $target->id]))
        ->assertForbidden();

    expect(OrganizationUser::query()->forMember($organization, $target)->first()->isDeactivated())->toBeFalse();
});

test('a member cannot deactivate themselves', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $actor = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($actor, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    actingAs($actor)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $actor->id]))
        ->assertForbidden();

    expect(OrganizationUser::query()->forMember($organization, $actor)->first()->isDeactivated())->toBeFalse();
});

test('an owner cannot be deactivated', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $actor = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($actor, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($actor)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $owner->id]))
        ->assertForbidden();

    expect(OrganizationUser::query()->forMember($organization, $owner)->first()->isDeactivated())->toBeFalse();
});

test('a membership in another organization cannot be deactivated from this one', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $stranger = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $stranger->id]))
        ->assertNotFound();

    expect(OrganizationUser::query()->forMember($stranger->currentOrganization, $stranger)->first()->isDeactivated())->toBeFalse();
});

test('deactivating an already deactivated member reports success and changes nothing', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();
    $first = OrganizationUser::query()->forMember($organization, $member)->first()->deactivated_at;

    $this->travel(1)->hours();

    actingAs($owner)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertRedirect();

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();

    expect($membership->deactivated_at->equalTo($first))->toBeTrue();
});

test('an owner with Deactivate members can reactivate a deactivated member', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($owner)
        ->post(route('members.reactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(OrganizationUser::query()->forMember($organization, $member)->first()->isDeactivated())->toBeFalse();

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertOk();
});

test('a deactivate and reactivate cycle leaves the role exactly as it was', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(fn(): Role => Role::factory()->withPermissions(OrganizationPermission::ManageProjects)->create());

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $role->id]);

    actingAs($owner)->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $member->id]));
    actingAs($owner)->post(route('members.reactivate', ['organization' => $organization->slug, 'user' => $member->id]));

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();

    expect($membership->role_id)->toBe($role->id)
        ->and($member->refresh()->hasOrganizationPermission($organization, OrganizationPermission::ManageProjects))->toBeTrue();
});

test('a member without Deactivate members cannot reactivate anyone', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $actor = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($actor, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $target = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($target, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $target)->first()->deactivate();

    actingAs($actor)
        ->post(route('members.reactivate', ['organization' => $organization->slug, 'user' => $target->id]))
        ->assertForbidden();

    expect(OrganizationUser::query()->forMember($organization, $target)->first()->isDeactivated())->toBeTrue();
});

test('a membership in another organization cannot be reactivated from this one', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $stranger = User::factory()->withOrganization()->create();
    OrganizationUser::query()->forMember($stranger->currentOrganization, $stranger)->first();

    actingAs($owner)
        ->post(route('members.reactivate', ['organization' => $organization->slug, 'user' => $stranger->id]))
        ->assertNotFound();
});

test('reactivating an already active member reports success and changes nothing', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->post(route('members.reactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertRedirect();

    expect(OrganizationUser::query()->forMember($organization, $member)->first()->isDeactivated())->toBeFalse();
});

test('deactivation leaves the project participation intact', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $projectId = $organization->run(function () use ($member) {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            'organization_id' => $project->organization_id,
            'project_id'      => $project->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $project->id;
    });

    actingAs($owner)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertRedirect();

    $stillThere = $organization->run(
        fn() => DB::table('project_user')
            ->where('project_id', $projectId)
            ->where('user_id', $member->id)
            ->exists()
    );

    expect($stillThere)->toBeTrue();
});

test('deactivation is recorded in the audit trail', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $membership = OrganizationUser::query()->forMember($organization, $member)->first();

    actingAs($owner)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertRedirect();

    $audit = Audit::query()
        ->where('auditable_type', $membership->getMorphClass())
        ->where('auditable_id', $membership->id)
        ->where('event', 'updated')
        ->latest('id')
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit->user_id)->toBe($owner->id)
        ->and($audit->new_values)->toHaveKey('deactivated_at');
});

test('a deactivated member detail page still opens and reports the state', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $member->id]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('member.id', $member->id)
                ->where('member.deactivatedAt', fn($value) => $value !== null)
        );
});

test('the Owner role holds Deactivate members, which is what makes the last-administrator guard unnecessary', function (): void {
    $ownerPermissions = DefaultOrganizationRoles::definitions()[DefaultOrganizationRoles::OWNER]['permissions'];

    expect($ownerPermissions)->toContain(OrganizationPermission::DeactivateMembers);
});

test('a deactivated member is signed out and sent to the login screen', function (): void {
    PlatformSetting::factory()->organizationCreationDisabled()->create();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertOk();

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => __('Your account has been deactivated. Contact your organization administrator.')]);

    $this->assertGuest();
});

test('a deactivated member is told in their own language', function (): void {
    PlatformSetting::factory()->organizationCreationDisabled()->create();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id, 'language' => 'pt']);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertSessionHasErrors(['email' => 'Sua conta foi desativada. Entre em contato com o administrador da sua organização.']);
});

test('a stranger still gets a not found response, so deactivation does not leak which organizations exist', function (): void {
    $user  = User::factory()->withOrganization()->create();
    $other = Organization::factory()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $other->slug]))
        ->assertNotFound();

    $this->assertAuthenticatedAs($user);
});

test('a member deactivated in one organization keeps the others', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $other = Organization::factory()->create();

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $other->users()->attach($member, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertRedirect($other->dashboardUrl());

    $this->assertAuthenticatedAs($member);

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $other->slug]))
        ->assertOk();
});

test('a deactivated organization disappears from the switcher', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $other = Organization::factory()->create();

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $other->users()->attach($member, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $other->slug]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('organizations', fn($organizations) => collect($organizations)->pluck('id')->doesntContain($organization->id))
        );
});

test('a member deactivated in their current organization lands on one they still belong to', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $other = Organization::factory()->create();

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $other->users()->attach($member, ['role_id' => $other->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($member)
        ->get(route('home'))
        ->assertRedirect($other->dashboardUrl());
});

test('a member deactivated in their only organization is blocked from the home page when organization creation is off', function (): void {
    PlatformSetting::factory()->organizationCreationDisabled()->create();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($member)
        ->get(route('home'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => __('Your account has been deactivated. Contact your organization administrator.')]);

    $this->assertGuest();
});

test('the deactivation message is shown once and a fresh visit to the login page has no error', function (): void {
    PlatformSetting::factory()->organizationCreationDisabled()->create();

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($member)
        ->get(route('home'))
        ->assertRedirect(route('login'));

    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('auth/login')
            ->where('errors.email', __('Your account has been deactivated. Contact your organization administrator.')));

    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('auth/login')
            ->missing('errors.email'));
});

test('a member deactivated in their only organization is moved to onboarding when organization creation is available', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($member)
        ->get(route('home'))
        ->assertRedirect(route('onboarding.organization.create'));

    $this->get(route('onboarding.organization.create'))->assertOk();

    $this->assertAuthenticatedAs($member);
});

test('a deactivated member on an organization page is moved to onboarding when organization creation is available', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $member)->first()->deactivate();

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertRedirect(route('onboarding.organization.create'));

    $this->assertAuthenticatedAs($member);
});

test('a user with no memberships at all still lands on onboarding', function (): void {
    $user = User::factory()->create(['current_organization_id' => null]);

    actingAs($user)
        ->get(route('home'))
        ->assertRedirect(route('onboarding.organization.create'));

    $this->assertAuthenticatedAs($user);
});

test('a deactivated member cannot be invited back in, because reactivation is the way back', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $gone = User::factory()->create([
        'current_organization_id' => $organization->id,
        'email'                   => 'gone@example.com',
    ]);
    $organization->users()->attach($gone, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    OrganizationUser::query()->forMember($organization, $gone)->first()->deactivate();

    actingAs($owner)
        ->post(route('invitations.store', ['organization' => $organization->slug]), [
            'emails' => ['gone@example.com'],
            'role'   => DefaultOrganizationRoles::MEMBER,
        ])
        ->assertSessionHasErrors('emails.0');

    expect(OrganizationUser::query()->forMember($organization, $gone)->first()->isDeactivated())->toBeTrue();
});

test('a product manager cannot deactivate a member of any role', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $target       = activeMemberOf($organization, $role);

    actingAs($manager)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $target->id]))
        ->assertForbidden();

    expect(OrganizationUser::query()->forMember($organization, $target)->first()->isDeactivated())->toBeFalse();
})->with([
    'workspace admin' => DefaultOrganizationRoles::ADMIN,
    'product manager' => DefaultOrganizationRoles::MANAGER,
    'developer'       => DefaultOrganizationRoles::MEMBER,
]);

test('a product manager cannot reactivate a member of any role', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $target       = activeMemberOf($organization, $role);

    OrganizationUser::query()->forMember($organization, $target)->first()->deactivate();

    actingAs($manager)
        ->post(route('members.reactivate', ['organization' => $organization->slug, 'user' => $target->id]))
        ->assertForbidden();

    expect(OrganizationUser::query()->forMember($organization, $target)->first()->isDeactivated())->toBeTrue();
})->with([
    'workspace admin' => DefaultOrganizationRoles::ADMIN,
    'product manager' => DefaultOrganizationRoles::MANAGER,
    'developer'       => DefaultOrganizationRoles::MEMBER,
]);

test('a workspace admin can deactivate and reactivate a member of any role below the owner', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $target       = activeMemberOf($organization, $role);

    actingAs($admin)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $target->id]))
        ->assertRedirect();

    expect(OrganizationUser::query()->forMember($organization, $target)->first()->isDeactivated())->toBeTrue();

    actingAs($admin)
        ->post(route('members.reactivate', ['organization' => $organization->slug, 'user' => $target->id]))
        ->assertRedirect();

    expect(OrganizationUser::query()->forMember($organization, $target)->first()->isDeactivated())->toBeFalse();
})->with([
    'workspace admin' => DefaultOrganizationRoles::ADMIN,
    'product manager' => DefaultOrganizationRoles::MANAGER,
    'developer'       => DefaultOrganizationRoles::MEMBER,
]);

test('a custom role with Deactivate members can only deactivate members below it', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(fn(): Role => Role::factory()
        ->withPermissions(OrganizationPermission::ManageMembers, OrganizationPermission::DeactivateMembers)
        ->create(['name' => 'Team Lead', 'slug' => 'team-lead']));

    $lead = User::factory()->create();
    $organization->users()->attach($lead, ['role_id' => $role->id]);

    $peer = User::factory()->create();
    $organization->users()->attach($peer, ['role_id' => $role->id]);

    $admin     = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    actingAs($lead)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $admin->id]))
        ->assertForbidden();

    actingAs($lead)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $peer->id]))
        ->assertForbidden();

    actingAs($lead)
        ->post(route('members.deactivate', ['organization' => $organization->slug, 'user' => $developer->id]))
        ->assertRedirect();

    expect(OrganizationUser::query()->forMember($organization, $admin)->first()->isDeactivated())->toBeFalse()
        ->and(OrganizationUser::query()->forMember($organization, $peer)->first()->isDeactivated())->toBeFalse()
        ->and(OrganizationUser::query()->forMember($organization, $developer)->first()->isDeactivated())->toBeTrue();
});
