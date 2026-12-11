<?php

declare(strict_types = 1);

use App\Enums\Language;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\PlatformSetting;
use App\Models\Role;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('can.organization reflects every permission for a user with all of them', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('can.organization.manageOrganization', true)
                ->where('can.organization.manageMembers', true)
                ->where('can.organization.manageRoles', true)
                ->where('can.organization.deleteOrganization', true)
        );
});

test('can.organization reflects only the permissions granted to a lesser role', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('can.organization.manageOrganization', false)
                ->where('can.organization.manageMembers', false)
                ->where('can.organization.manageRoles', false)
                ->where('can.organization.deleteOrganization', false)
        );
});

test('can.organization.viewTeamScreencasts follows the role default permissions', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($manager)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.viewTeamScreencasts', true));

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.viewTeamScreencasts', false));
});

test('can.organization.manageAlerts is granted to owners and not to members', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->get(route('time.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.manageAlerts', true));

    actingAs($member)
        ->get(route('time.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.manageAlerts', false));
});

test('organizations prop exposes the role display name instead of the raw slug', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('organizations.0.role', DefaultOrganizationRoles::definitions()[DefaultOrganizationRoles::MEMBER]['name'])
        );
});

test('can.organization.updateMonitoring is true for a non-owner member holding only ManageOrganization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(function () {
        $role = Role::factory()->create(['name' => 'Settings Manager', 'slug' => 'settings-manager']);
        $role->rolePermissions()->create(['permission' => OrganizationPermission::ManageOrganization->value]);

        return $role;
    });

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor($role->slug)]);

    actingAs($member)
        ->get(editTimeUrl($organization))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('can.organization.manageOrganization', true)
                ->where('can.organization.updateMonitoring', true)
                ->where('can.organization.deleteOrganization', false)
        );
});

test('can.organization is all false for a user with no current organization', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('onboarding.organization.create'))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('can.organization.manageOrganization', false)
                ->where('can.organization.manageMembers', false)
                ->where('can.organization.manageRoles', false)
                ->where('can.organization.deleteOrganization', false)
        );
});

test('can.organization.manageIntegrations is true for the owner and a workspace admin', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $admin->update(['current_organization_id' => $organization->id]);

    foreach ([$owner, $admin] as $user) {
        actingAs($user)
            ->get(editTimeUrl($organization))
            ->assertInertia(fn(Assert $page) => $page->where('can.organization.manageIntegrations', true));
    }
});

test('can.organization.manageIntegrations is false for managers, developers and custom roles holding ManageOrganization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(function () {
        $role = Role::factory()->create(['name' => 'Settings Manager', 'slug' => 'settings-manager']);
        $role->rolePermissions()->create(['permission' => OrganizationPermission::ManageOrganization->value]);

        return $role;
    });

    foreach ([DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER, $role->slug] as $slug) {
        $member = activeMemberOf($organization, $slug);
        $member->update(['current_organization_id' => $organization->id]);

        actingAs($member)
            ->get(editTimeUrl($organization))
            ->assertInertia(fn(Assert $page) => $page->where('can.organization.manageIntegrations', false));
    }
});

test('can.organization.viewReports is true for owners, admins and managers and false for a developer', function (string $role, bool $expected): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $user = activeMemberOf($organization, $role);
    $user->update(['current_organization_id' => $organization->id]);

    actingAs($user)
        ->get(route('time.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization.viewReports', $expected));
})->with([
    'owner'     => [DefaultOrganizationRoles::OWNER, true],
    'admin'     => [DefaultOrganizationRoles::ADMIN, true],
    'manager'   => [DefaultOrganizationRoles::MANAGER, true],
    'developer' => [DefaultOrganizationRoles::MEMBER, false],
]);

test('can.createOrganization is true while organization creation has not been turned off', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('can.createOrganization', true));
});

test('can.createOrganization is false for every user once organization creation is turned off', function (): void {
    $owner                      = User::factory()->withOrganization()->create();
    $userWithoutAnyOrganization = User::factory()->create();

    PlatformSetting::factory()->organizationCreationDisabled()->create();

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $owner->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('can.createOrganization', false));

    actingAs($userWithoutAnyOrganization)
        ->get(route('onboarding.organization.create'))
        ->assertInertia(fn(Assert $page) => $page->where('can.createOrganization', false));
});

test('shares the member language and the available languages', function (): void {
    $user = User::factory()->withOrganization()->speaking(Language::Pt)->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('locale', 'pt')
                ->where('availableLocales', [
                    ['value' => 'en', 'label' => 'English'],
                    ['value' => 'pt', 'label' => 'Português'],
                    ['value' => 'es', 'label' => 'Español'],
                ])
        );
});

test('shares english on a guest page', function (): void {
    $this->get(route('login'))
        ->assertInertia(fn(Assert $page) => $page->where('locale', 'en')->has('availableLocales', 3));
});

test('shares english when the stored language is unsupported', function (): void {
    $user = User::factory()->withOrganization()->create();

    DB::table('users')->where('id', $user->id)->update(['language' => 'fr']);

    actingAs($user->fresh())
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('locale', 'en'));
});

test('securityOpenEvents counts the open security events of the current organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () use ($owner): void {
        SuspiciousActivityEvent::factory()->count(3)->create();
        SuspiciousActivityEvent::factory()->reviewed($owner)->create();
        SuspiciousActivityEvent::factory()->dismissed($owner)->create();
    });

    actingAs($owner)
        ->get(route('time.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('securityOpenEvents', 3));
});

test('securityOpenEvents is null without the view security events permission', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($manager, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $organization->run(fn() => SuspiciousActivityEvent::factory()->create());

    actingAs($manager)
        ->get(route('time.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('securityOpenEvents', null));
});

test('securityOpenEvents is null for a user with no current organization', function (): void {
    actingAs(User::factory()->create())
        ->get(route('onboarding.organization.create'))
        ->assertInertia(fn(Assert $page) => $page->where('securityOpenEvents', null));
});

test('securityOpenEvents on a page outside the organization counts only the current organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $other        = Organization::factory()->create();

    $organization->run(fn() => SuspiciousActivityEvent::factory()->count(2)->create());
    $other->run(fn() => SuspiciousActivityEvent::factory()->count(5)->create());

    actingAs($owner)
        ->get(route('profile.edit'))
        ->assertInertia(fn(Assert $page) => $page->where('securityOpenEvents', 2));
});

test('can.organization turns every permission and ability off for a user with no current organization', function (): void {
    actingAs(User::factory()->create())
        ->get(route('onboarding.organization.create'))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization', [
            'manageOrganization'  => false,
            'manageMembers'       => false,
            'deactivateMembers'   => false,
            'manageRoles'         => false,
            'manageProjects'      => false,
            'manageAlerts'        => false,
            'manageTeamTime'      => false,
            'approveTimeOff'      => false,
            'viewTeamScreencasts' => false,
            'viewTeamDashboard'   => false,
            'viewUserDashboard'   => false,
            'viewSecurityEvents'  => false,
            'updateMonitoring'    => false,
            'manageIntegrations'  => false,
            'manageFeatures'      => false,
            'deleteOrganization'  => false,
            'viewCompanyInsights' => false,
            'manageWorkHours'     => false,
            'viewReports'         => false,
            'requestTimeOff'      => false,
        ]));
});

test('can.organization grants a developer only their own dashboard and time off requests', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $member->update(['current_organization_id' => $organization->id]);

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization', [
            'manageOrganization'  => false,
            'manageMembers'       => false,
            'deactivateMembers'   => false,
            'manageRoles'         => false,
            'manageProjects'      => false,
            'manageAlerts'        => false,
            'manageTeamTime'      => false,
            'approveTimeOff'      => false,
            'viewTeamScreencasts' => false,
            'viewTeamDashboard'   => false,
            'viewUserDashboard'   => true,
            'viewSecurityEvents'  => false,
            'updateMonitoring'    => false,
            'manageIntegrations'  => false,
            'manageFeatures'      => false,
            'deleteOrganization'  => false,
            'viewCompanyInsights' => false,
            'manageWorkHours'     => false,
            'viewReports'         => false,
            'requestTimeOff'      => true,
        ]));
});

test('can.organization grants a workspace admin every dashboard but not the owner abilities', function (): void {
    $organization = Organization::factory()->create();
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $admin->update(['current_organization_id' => $organization->id]);

    actingAs($admin)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('can.organization', [
            'manageOrganization'  => true,
            'manageMembers'       => true,
            'deactivateMembers'   => true,
            'manageRoles'         => true,
            'manageProjects'      => true,
            'manageAlerts'        => true,
            'manageTeamTime'      => true,
            'approveTimeOff'      => true,
            'viewTeamScreencasts' => true,
            'viewTeamDashboard'   => true,
            'viewUserDashboard'   => true,
            'viewSecurityEvents'  => true,
            'updateMonitoring'    => true,
            'manageIntegrations'  => true,
            'manageFeatures'      => true,
            'deleteOrganization'  => false,
            'viewCompanyInsights' => true,
            'manageWorkHours'     => false,
            'viewReports'         => true,
            'requestTimeOff'      => true,
        ]));
});

test('can.organization grants every permission to an owner whose role is missing some of them', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    overrideOrganizationPermission($organization, $owner, OrganizationPermission::ViewSecurityEvents, false);
    overrideOrganizationPermission($organization, $owner, OrganizationPermission::ViewTeamDashboard, false);

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(function (Assert $page): void {
            foreach (OrganizationPermission::cases() as $permission) {
                $page->where('can.organization.' . Str::camel($permission->name), true);
            }
        });
});
