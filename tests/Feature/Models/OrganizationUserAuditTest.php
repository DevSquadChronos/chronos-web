<?php

declare(strict_types = 1);

use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use OwenIt\Auditing\Models\Audit;

use function Pest\Laravel\actingAs;

test('changing a member role writes an audit record', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $membership = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $member->id)
        ->first();

    actingAs($owner);
    $membership->update(['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);

    $audit = Audit::query()
        ->where('auditable_type', OrganizationUser::class)
        ->where('auditable_id', $membership->id)
        ->where('event', 'updated')
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit->user_id)->toBe($owner->id)
        ->and($audit->old_values['role_id'])->toBe($organization->roleIdFor(DefaultOrganizationRoles::MEMBER))
        ->and($audit->new_values['role_id'])->toBe($organization->roleIdFor(DefaultOrganizationRoles::MANAGER));
});
