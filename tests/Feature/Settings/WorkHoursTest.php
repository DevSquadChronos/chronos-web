<?php

declare(strict_types = 1);

use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

function workHoursUrl(User $owner, ?User $member = null): string
{
    $organization = $owner->currentOrganization;

    return $member === null
        ? route('workHours.update', ['organization' => $organization->slug])
        : route('workHours.members.update', ['organization' => $organization->slug, 'user' => $member->id]);
}

test('the owner sees the workspace default and every active member override', function (): void {
    $owner        = User::factory()->withOrganization()->create(['name' => 'Ana Owner']);
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $member->update(['name' => 'Bruno Member']);
    $organization->users()->updateExistingPivot($member->id, ['expected_weekly_hours' => 30]);
    $former = activeMemberOf($organization);
    $organization->users()->updateExistingPivot($former->id, ['deactivated_at' => now()]);

    actingAs($owner)->get(route('workHours.edit', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('organization-settings/work-hours')
            ->where('can.organization.manageWorkHours', true)
            ->where('expectedWeeklyHours', 40)
            ->has('members', 2)
            ->where('members.0.name', 'Ana Owner')
            ->where('members.0.expectedWeeklyHours', null)
            ->where('members.1.expectedWeeklyHours', 30));
});

test('admin work hours does not reveal a member personal target', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    OrganizationUser::query()->forMember($organization, $member)->firstOrFail()
        ->update(['default_target_minutes' => 450]);

    $members = actingAs($owner)
        ->get(route('workHours.edit', ['organization' => $organization->slug]))
        ->assertOk()
        ->viewData('page')['props']['members'];

    foreach ($members as $row) {
        expect($row)->not->toHaveKey('defaultTargetMinutes')
            ->and($row)->not->toHaveKey('default_target_minutes');
    }
});

test('the owner changes the workspace default', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)->put(workHoursUrl($owner), ['expected_weekly_hours' => 36.5])->assertRedirect();

    expect($owner->currentOrganization->fresh()->expectedWeeklyHours())->toBe(36.5);
});

test('expected hours must be between 0 and 80 in half hours', function (mixed $hours): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)->put(workHoursUrl($owner), ['expected_weekly_hours' => $hours])
        ->assertSessionHasErrors('expected_weekly_hours');
})->with([
    'missing'      => [null],
    'over 80'      => [81],
    'negative'     => [-1],
    'not a half'   => [30.3],
    'not a number' => ['forty'],
]);

test('the owner sets and clears a member override', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    actingAs($owner)->put(workHoursUrl($owner, $member), ['expected_weekly_hours' => 20])->assertRedirect();

    expect($organization->users()->find($member->id)->pivot->expected_weekly_hours)->toBe('20.0');

    actingAs($owner)->delete(route('workHours.members.destroy', ['organization' => $organization->slug, 'user' => $member->id]))->assertRedirect();

    expect($organization->users()->find($member->id)->pivot->expected_weekly_hours)->toBeNull();
});

test('a person outside the workspace cannot be given an override', function (): void {
    $owner    = User::factory()->withOrganization()->create();
    $stranger = User::factory()->create();

    actingAs($owner)->put(workHoursUrl($owner, $stranger), ['expected_weekly_hours' => 20])->assertNotFound();
});

test('only the owner manages expected hours', function (string $role): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $viewer       = activeMemberOf($organization, $role);
    $viewer->update(['current_organization_id' => $organization->id]);

    actingAs($viewer)->get(route('workHours.edit', ['organization' => $organization->slug]))->assertForbidden();
    actingAs($viewer)->put(workHoursUrl($owner), ['expected_weekly_hours' => 10])->assertForbidden();
    actingAs($viewer)->put(workHoursUrl($owner, $viewer), ['expected_weekly_hours' => 10])->assertForbidden();
    actingAs($viewer)->delete(route('workHours.members.destroy', ['organization' => $organization->slug, 'user' => $viewer->id]))->assertForbidden();

    expect($organization->fresh()->expectedWeeklyHours())->toBe(40.0);
})->with([DefaultOrganizationRoles::ADMIN, DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER]);

test('a product manager who opens the company dashboard is not offered the work hours settings', function (): void {
    $manager = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->create();

    actingAs($manager)->get(companyDashboardUrl($manager->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('can.organization.viewCompanyInsights', true)
            ->where('can.organization.manageWorkHours', false));
});
