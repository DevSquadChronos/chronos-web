<?php

declare(strict_types = 1);

use App\Features\ProductManagerReportingLine;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Notification;
use Laravel\Pennant\Feature;

use function Pest\Laravel\actingAs;

function lifecycleSetup(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    Feature::for($organization)->activate(ProductManagerReportingLine::class);

    return [$owner, $organization];
}

function lifecycleManager(object $organization, string $role = DefaultOrganizationRoles::MANAGER): User
{
    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor($role)]);

    return $member;
}

function lifecycleMembership(object $organization, User $member): OrganizationUser
{
    return OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $member->id)
        ->first();
}

test('a reporting line can be changed to a different product manager', function (): void {
    [$owner, $organization] = lifecycleSetup();

    $junior = lifecycleManager($organization);
    $first  = lifecycleManager($organization);
    $second = lifecycleManager($organization);

    lifecycleMembership($organization, $junior)->update(['reports_to_user_id' => $first->id]);

    actingAs($owner)
        ->patch(route('members.reports-to.update', ['organization' => $organization->slug, 'user' => $junior->id]), [
            'reports_to' => $second->id,
        ])
        ->assertSessionHasNoErrors();

    expect(lifecycleMembership($organization, $junior)->reports_to_user_id)->toBe($second->id);
});

test('a reporting line can be cleared', function (): void {
    [$owner, $organization] = lifecycleSetup();

    $junior = lifecycleManager($organization);
    $senior = lifecycleManager($organization);

    lifecycleMembership($organization, $junior)->update(['reports_to_user_id' => $senior->id]);

    actingAs($owner)
        ->patch(route('members.reports-to.update', ['organization' => $organization->slug, 'user' => $junior->id]), [
            'reports_to' => null,
        ])
        ->assertSessionHasNoErrors();

    expect(lifecycleMembership($organization, $junior)->reports_to_user_id)->toBeNull();
});

test('changing a product manager to another role clears their own and incoming reporting lines', function (): void {
    [$owner, $organization] = lifecycleSetup();

    $senior = lifecycleManager($organization);
    $middle = lifecycleManager($organization);
    $junior = lifecycleManager($organization);

    lifecycleMembership($organization, $middle)->update(['reports_to_user_id' => $senior->id]);
    lifecycleMembership($organization, $junior)->update(['reports_to_user_id' => $middle->id]);

    actingAs($owner)
        ->patch(route('members.role.update', ['organization' => $organization->slug, 'user' => $middle->id]), [
            'role' => DefaultOrganizationRoles::MEMBER,
        ])
        ->assertSessionHasNoErrors();

    expect(lifecycleMembership($organization, $middle)->reports_to_user_id)->toBeNull()
        ->and(lifecycleMembership($organization, $junior)->reports_to_user_id)->toBeNull();
});

test('transferring ownership to a product manager clears their own and incoming reporting lines', function (): void {
    Notification::fake();
    [$owner, $organization] = lifecycleSetup();

    $leader      = lifecycleManager($organization);
    $candidate   = lifecycleManager($organization);
    $report      = lifecycleManager($organization);
    $otherLeader = lifecycleManager($organization);
    $bystander   = lifecycleManager($organization);

    lifecycleMembership($organization, $candidate)->update(['reports_to_user_id' => $leader->id]);
    lifecycleMembership($organization, $report)->update(['reports_to_user_id' => $candidate->id]);
    lifecycleMembership($organization, $bystander)->update(['reports_to_user_id' => $otherLeader->id]);

    actingAs($owner)
        ->put(route('organization.ownership.update', ['organization' => $organization->slug]), [
            'user_id'  => $candidate->id,
            'password' => 'password',
        ])
        ->assertSessionHasNoErrors();

    expect(lifecycleMembership($organization, $candidate)->reports_to_user_id)->toBeNull()
        ->and(lifecycleMembership($organization, $report)->reports_to_user_id)->toBeNull()
        ->and(lifecycleMembership($organization, $bystander)->reports_to_user_id)->toBe($otherLeader->id);
});

test('handing ownership over on account deletion clears the new owner\'s reporting lines in that organization only', function (): void {
    Notification::fake();
    [$owner, $organization] = lifecycleSetup();

    $leader      = lifecycleManager($organization);
    $candidate   = lifecycleManager($organization);
    $report      = lifecycleManager($organization);
    $otherLeader = lifecycleManager($organization);
    $bystander   = lifecycleManager($organization);

    lifecycleMembership($organization, $candidate)->update(['reports_to_user_id' => $leader->id]);
    lifecycleMembership($organization, $report)->update(['reports_to_user_id' => $candidate->id]);
    lifecycleMembership($organization, $bystander)->update(['reports_to_user_id' => $otherLeader->id]);

    $elsewhere = Organization::factory()->create();
    Feature::for($elsewhere)->activate(ProductManagerReportingLine::class);
    $elsewhereLeader = lifecycleManager($elsewhere);
    $elsewhere->users()->attach($candidate, ['role_id' => $elsewhere->roleIdFor(DefaultOrganizationRoles::MANAGER)]);
    lifecycleMembership($elsewhere, $candidate)->update(['reports_to_user_id' => $elsewhereLeader->id]);

    actingAs($owner)
        ->delete(route('profile.destroy'), [
            'password'   => 'password',
            'new_owners' => [$organization->id => $candidate->id],
        ])
        ->assertSessionHasNoErrors();

    expect(lifecycleMembership($organization, $candidate)->reports_to_user_id)->toBeNull()
        ->and(lifecycleMembership($organization, $report)->reports_to_user_id)->toBeNull()
        ->and(lifecycleMembership($organization, $bystander)->reports_to_user_id)->toBe($otherLeader->id)
        ->and(lifecycleMembership($elsewhere, $candidate)->reports_to_user_id)->toBe($elsewhereLeader->id);
});

test('removing a membership clears reporting lines that point at that member', function (): void {
    [, $organization] = lifecycleSetup();

    $senior = lifecycleManager($organization);
    $junior = lifecycleManager($organization);

    lifecycleMembership($organization, $junior)->update(['reports_to_user_id' => $senior->id]);

    lifecycleMembership($organization, $senior)->delete();

    expect(lifecycleMembership($organization, $junior)->reports_to_user_id)->toBeNull();
});

test('deactivating a product manager preserves the reporting line', function (): void {
    [, $organization] = lifecycleSetup();

    $senior = lifecycleManager($organization);
    $junior = lifecycleManager($organization);

    lifecycleMembership($organization, $junior)->update(['reports_to_user_id' => $senior->id]);

    lifecycleMembership($organization, $junior)->deactivate();
    lifecycleMembership($organization, $senior)->deactivate();

    expect(lifecycleMembership($organization, $junior)->reports_to_user_id)->toBe($senior->id);

    lifecycleMembership($organization, $junior)->reactivate();

    expect(lifecycleMembership($organization, $junior)->reports_to_user_id)->toBe($senior->id);
});
