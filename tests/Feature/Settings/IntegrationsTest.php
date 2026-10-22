<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\JiraConnection;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

dataset('integration pages', [
    'catalog'   => ['integrations.index', 'organization-settings/integrations'],
    'jira page' => ['integrations.jira.show', 'organization-settings/jira-integration'],
]);

test('the owner sees the page with jira not connected', function (string $routeName, string $component) {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(route($routeName, ['organization' => $owner->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component($component)->where('jiraConnected', false));
})->with('integration pages');

test('a workspace admin sees the page', function (string $routeName, string $component) {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs(activeMemberOf($organization, DefaultOrganizationRoles::ADMIN))
        ->get(route($routeName, ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component($component));
})->with('integration pages');

test('jira shows as connected once the organization has a jira connection', function (string $routeName) {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(fn() => JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]));

    actingAs($owner)
        ->get(route($routeName, ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('jiraConnected', true));
})->with('integration pages');

test('managers, developers and custom roles holding ManageOrganization are forbidden', function (string $routeName) {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(function () {
        $role = Role::factory()->create(['name' => 'Settings Manager', 'slug' => 'settings-manager']);
        $role->rolePermissions()->create(['permission' => OrganizationPermission::ManageOrganization->value]);

        return $role;
    });

    foreach ([DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER, $role->slug] as $slug) {
        actingAs(activeMemberOf($organization, $slug))
            ->get(route($routeName, ['organization' => $organization->slug]))
            ->assertForbidden();
    }
})->with('integration pages');

test('guests are redirected to login', function (string $routeName) {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;

    get(route($routeName, ['organization' => $organization->slug]))
        ->assertRedirect(route('login'));
})->with('integration pages');
