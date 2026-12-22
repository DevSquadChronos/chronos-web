<?php

declare(strict_types = 1);

use App\Features\ProductManagerReportingLine;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

use function Pest\Laravel\actingAs;

function reportsToOrganization(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    Feature::for($organization)->activate(ProductManagerReportingLine::class);

    return [$owner, $organization];
}

function attachMember(object $organization, string $role = DefaultOrganizationRoles::MANAGER): User
{
    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor($role)]);

    return $member;
}

function reportsToMembership(object $organization, User $member): OrganizationUser
{
    return OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $member->id)
        ->first();
}

test('an owner assigns a reporting line between two product managers', function (): void {
    [$owner, $organization] = reportsToOrganization();

    $junior = attachMember($organization);
    $senior = attachMember($organization);

    actingAs($owner)
        ->from(route('members.show', ['organization' => $organization->slug, 'user' => $junior->id]))
        ->patch(route('members.reports-to.update', ['organization' => $organization->slug, 'user' => $junior->id]), [
            'reports_to' => $senior->id,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('members.show', ['organization' => $organization->slug, 'user' => $junior->id]));

    expect(reportsToMembership($organization, $junior)->reports_to_user_id)->toBe($senior->id);
});

test('the reports-to options list only other product managers', function (): void {
    [$owner, $organization] = reportsToOrganization();

    $junior = attachMember($organization);
    $senior = attachMember($organization);
    attachMember($organization, DefaultOrganizationRoles::MEMBER);

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $junior->id]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->component('members/show')
                ->where('reportingLine.enabled', true)
                ->where('reportingLine.options', fn($options) => collect($options)->pluck('value')->all() === [$senior->id])
        );
});

test('a non product manager member has no reporting line field', function (): void {
    [$owner, $organization] = reportsToOrganization();

    $developer = attachMember($organization, DefaultOrganizationRoles::MEMBER);

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $developer->id]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->component('members/show')
                ->where('reportingLine.enabled', false)
        );
});

test('the reporting line is hidden and the endpoint 404s when the flag is off', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $junior = attachMember($organization);
    $senior = attachMember($organization);

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $junior->id]))
        ->assertInertia(fn(Assert $page) => $page->where('reportingLine.enabled', false));

    actingAs($owner)
        ->patch(route('members.reports-to.update', ['organization' => $organization->slug, 'user' => $junior->id]), [
            'reports_to' => $senior->id,
        ])
        ->assertNotFound();
});

test('a product manager cannot be set to report to themselves', function (): void {
    [$owner, $organization] = reportsToOrganization();

    $manager = attachMember($organization);

    actingAs($owner)
        ->patch(route('members.reports-to.update', ['organization' => $organization->slug, 'user' => $manager->id]), [
            'reports_to' => $manager->id,
        ])
        ->assertSessionHasErrors(['reports_to']);

    expect(reportsToMembership($organization, $manager)->reports_to_user_id)->toBeNull();
});

test('a reporting cycle is rejected', function (): void {
    [$owner, $organization] = reportsToOrganization();

    $firstManager  = attachMember($organization);
    $secondManager = attachMember($organization);

    reportsToMembership($organization, $firstManager)->update(['reports_to_user_id' => $secondManager->id]);

    actingAs($owner)
        ->patch(route('members.reports-to.update', ['organization' => $organization->slug, 'user' => $secondManager->id]), [
            'reports_to' => $firstManager->id,
        ])
        ->assertSessionHasErrors(['reports_to']);

    expect(reportsToMembership($organization, $secondManager)->reports_to_user_id)->toBeNull();
});

test('a product manager without ManageRoles cannot set a reporting line', function (): void {
    [, $organization] = reportsToOrganization();

    $actingManager = attachMember($organization);
    $junior        = attachMember($organization);
    $senior        = attachMember($organization);

    actingAs($actingManager)
        ->patch(route('members.reports-to.update', ['organization' => $organization->slug, 'user' => $junior->id]), [
            'reports_to' => $senior->id,
        ])
        ->assertForbidden();
});

test('direct reports are listed on a product manager page', function (): void {
    [$owner, $organization] = reportsToOrganization();

    $senior = attachMember($organization);
    $junior = attachMember($organization);

    reportsToMembership($organization, $junior)->update(['reports_to_user_id' => $senior->id]);

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $senior->id]))
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('reportingLine.directReports', fn($reports) => collect($reports)->pluck('id')->all() === [$junior->id])
        );
});

test('a member without ManageRoles cannot open the member detail page', function (): void {
    [, $organization] = reportsToOrganization();

    $manager = attachMember($organization);
    $other   = attachMember($organization);

    actingAs($manager)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $other->id]))
        ->assertForbidden();
});

test('the member page shows who a product manager reports to', function (): void {
    [$owner, $organization] = reportsToOrganization();

    $junior = attachMember($organization);
    $senior = attachMember($organization);
    reportsToMembership($organization, $junior)->update(['reports_to_user_id' => $senior->id]);

    actingAs($owner)
        ->get(route('members.show', ['organization' => $organization->slug, 'user' => $junior->id]))
        ->assertInertia(fn(Assert $page) => $page->where('reportingLine.reportsTo', ['id' => $senior->id, 'name' => $senior->name]));
});
