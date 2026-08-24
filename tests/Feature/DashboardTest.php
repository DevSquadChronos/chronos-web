<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Foundation\Vite;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('guests are redirected to the login page', function () {
    $organization = Organization::factory()->create();

    get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertRedirect(route('login'));
});

test('unverified users are redirected to verification notice', function () {
    $organization = Organization::factory()->create();
    $user         = User::factory()->unverified()->create();
    $organization->addOwner($user);

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertRedirect(route('verification.notice'));
});

test('an unknown organization slug is a 404, not a 500', function () {
    get('/not-a-real-slug/dashboard')
        ->assertNotFound();
});

test('users without an organization are redirected to onboarding', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('home'))
        ->assertRedirect(route('onboarding.organization.create'));
});

test('a user removed from their current organization is redirected to onboarding, not a 404', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $organization->users()->detach($user);

    actingAs($user)
        ->get(route('home'))
        ->assertRedirect(route('onboarding.organization.create'));
});

test('authenticated users can visit their organization dashboard', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('dashboard'));
});

test('the get started checklist reflects an organization with nothing set up yet', function () {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('getStarted.projectCreated', false)
            ->where('getStarted.taskAdded', false)
            ->where('getStarted.teamInvited', false));
});

test('the get started checklist marks steps done as the organization fills them in', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $organization->run(function () {
        Project::factory()->create();
    });

    OrganizationInvitation::factory()->create(['organization_id' => $organization->id]);

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('getStarted.projectCreated', true)
            ->where('getStarted.taskAdded', false)
            ->where('getStarted.teamInvited', true));
});

test('the get started checklist marks a task as done once one exists', function () {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $organization->run(function () {
        Task::factory()->create();
    });

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted.taskAdded', true));
});

test('the get started checklist counts a second member as an invited team', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    actingAs($owner)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted.teamInvited', true));
});

test('the get started checklist is hidden from members who are not the organization owner', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role' => DefaultOrganizationRoles::ADMIN]);

    actingAs($admin)
        ->get(route('dashboard.index', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted', null));
});

test('the dashboard does not rewrite asset urls to the tenant asset route', function () {
    app(Vite::class)->useHotFile(storage_path('framework/testing/definitely-not-hot'));

    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.index', ['organization' => $user->currentOrganization->slug]))
        ->assertOk()
        ->assertSee('/build/', false)
        ->assertDontSee('/tenancy/assets/', false);
});
