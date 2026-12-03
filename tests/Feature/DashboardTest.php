<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationUser;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('guests are redirected to the login page', function (): void {
    $organization = Organization::factory()->create();

    get(route('dashboard.team', ['organization' => $organization->slug]))
        ->assertRedirect(route('login'));
});

test('unverified users are redirected to verification notice', function (): void {
    $organization = Organization::factory()->create();
    $user         = User::factory()->unverified()->create();
    $organization->addOwner($user);

    actingAs($user)
        ->get(route('dashboard.team', ['organization' => $organization->slug]))
        ->assertRedirect(route('verification.notice'));
});

test('an unknown organization slug is a 404, not a 500', function (): void {
    get('/not-a-real-slug/dashboard')
        ->assertNotFound();
});

test('users without an organization are redirected to onboarding', function (): void {
    $user = User::factory()->create();

    actingAs($user)
        ->get(route('home'))
        ->assertRedirect(route('onboarding.organization.create'));
});

test('a user removed from their current organization is redirected to onboarding, not a 404', function (): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $organization->users()->detach($user);

    actingAs($user)
        ->get(route('home'))
        ->assertRedirect(route('onboarding.organization.create'));
});

test('an owner can visit their organization admin dashboard', function (): void {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.admin', ['organization' => $user->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('dashboard/admin'));
});

test('the get started checklist reflects an organization with nothing set up yet', function (): void {
    $user = User::factory()->withOrganization()->create();

    actingAs($user)
        ->get(route('dashboard.admin', ['organization' => $user->currentOrganization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('getStarted.projectCreated', false)
            ->where('getStarted.taskAdded', false)
            ->where('getStarted.teamInvited', false));
});

test('the get started checklist ignores the google calendar project and its event tasks', function (): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $organization->run(function () use ($user): void {
        $calendarProject = Project::factory()->create(['name' => Project::CALENDAR_NAME, 'is_calendar' => true]);
        Task::factory()->create(['project_id' => $calendarProject->id, 'user_id' => $user->id, 'calendar_event_id' => 'standup_20261106T123000Z']);
    });

    actingAs($user)
        ->get(route('dashboard.admin', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('getStarted.projectCreated', false)
            ->where('getStarted.taskAdded', false));
});

test('a new owner lands on the company dashboard and sees the get started checklist there', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->followingRedirects()
        ->get(route('dashboard.landing', ['organization' => $owner->currentOrganization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('dashboard/company')
            ->where('getStarted.projectCreated', false)
            ->where('getStarted.taskAdded', false)
            ->where('getStarted.teamInvited', false));
});

test('the get started checklist marks steps done as the organization fills them in', function (): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $organization->run(function (): void {
        Project::factory()->create();
    });

    OrganizationInvitation::factory()->create(['organization_id' => $organization->id]);

    actingAs($user)
        ->get(route('dashboard.admin', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('getStarted.projectCreated', true)
            ->where('getStarted.taskAdded', false)
            ->where('getStarted.teamInvited', true));
});

test('the get started checklist marks a task as done once one exists', function (): void {
    $user         = User::factory()->withOrganization()->create();
    $organization = $user->currentOrganization;

    $organization->run(function (): void {
        Task::factory()->create();
    });

    actingAs($user)
        ->get(route('dashboard.admin', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted.taskAdded', true));
});

test('the get started checklist counts a second member as an invited team', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->get(route('dashboard.admin', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted.teamInvited', true));
});

test('the get started checklist is hidden from members who are not the organization owner', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($admin)
        ->get(route('dashboard.admin', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted', null));
});

function completeGetStartedSteps(Organization $organization): void
{
    $organization->run(function (): void {
        Project::factory()->create();
        Task::factory()->create();
    });

    OrganizationInvitation::factory()->create(['organization_id' => $organization->id]);
}

function getStartedDismissedAt(Organization $organization, User $user): ?CarbonInterface
{
    return OrganizationUser::query()
        ->forMember($organization, $user)
        ->first()
        ?->get_started_dismissed_at;
}

test('an owner whose organization finished every step no longer sees the checklist', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    completeGetStartedSteps($organization);

    actingAs($owner)
        ->get(route('dashboard.admin', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted', null));

    expect(getStartedDismissedAt($organization, $owner))->not->toBeNull();
});

test('the checklist stays hidden after a finished step is undone', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    completeGetStartedSteps($organization);

    actingAs($owner)->get(route('dashboard.admin', ['organization' => $organization->slug]));

    $organization->run(fn() => Project::query()->delete());

    actingAs($owner)
        ->get(route('dashboard.admin', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted', null));
});

test('finishing the checklist hides it for every owner of the organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $coOwner = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->addOwner($coOwner);

    completeGetStartedSteps($organization);

    actingAs($owner)->get(route('dashboard.admin', ['organization' => $organization->slug]));

    $organization->run(fn() => Project::query()->delete());

    actingAs($coOwner)
        ->get(route('dashboard.admin', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted', null));

    expect(getStartedDismissedAt($organization, $coOwner))->not->toBeNull();
});

test('an owner with a step outstanding sees progress and nothing is recorded', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function (): void {
        Project::factory()->create();
    });

    actingAs($owner)
        ->get(route('dashboard.admin', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('getStarted.projectCreated', true)
            ->where('getStarted.taskAdded', false)
            ->where('getStarted.teamInvited', false)
            ->missing('getStarted.dismissible'));

    expect(getStartedDismissedAt($organization, $owner))->toBeNull();
});

test('a non-owner visit does not record the checklist as finished', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    completeGetStartedSteps($organization);

    actingAs($admin)
        ->get(route('dashboard.admin', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted', null));

    expect(getStartedDismissedAt($organization, $owner))->toBeNull();
});

test('an earlier dismissal keeps its original moment', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $coOwner = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->addOwner($coOwner);

    $earlier = now()->subWeek()->startOfSecond();

    OrganizationUser::query()
        ->forMember($organization, $coOwner)
        ->update(['get_started_dismissed_at' => $earlier]);

    completeGetStartedSteps($organization);

    actingAs($owner)->get(route('dashboard.admin', ['organization' => $organization->slug]));

    expect(getStartedDismissedAt($organization, $coOwner)?->equalTo($earlier))->toBeTrue()
        ->and(getStartedDismissedAt($organization, $owner))->not->toBeNull();
});

test('finishing the checklist in one organization leaves another organization alone', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $other = Organization::factory()->create();
    $other->addOwner($owner);

    completeGetStartedSteps($organization);

    actingAs($owner)
        ->get(route('dashboard.admin', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted', null));

    expect(getStartedDismissedAt($other, $owner))->toBeNull();

    actingAs($owner)
        ->get(route('dashboard.admin', ['organization' => $other->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('getStarted.projectCreated', false));
});

test('the get started checklist can no longer be dismissed by hand', function (): void {
    expect(Route::has('dashboard.getStarted.destroy'))->toBeFalse();
});
