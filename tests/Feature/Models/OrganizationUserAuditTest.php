<?php

declare(strict_types = 1);

use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use OwenIt\Auditing\Models\Audit;

use function Pest\Laravel\actingAs;

test('changing a member role writes an audit record', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role' => DefaultOrganizationRoles::MEMBER]);

    $membership = OrganizationUser::query()
        ->where('organization_id', $organization->id)
        ->where('user_id', $member->id)
        ->first();

    actingAs($owner);
    $membership->update(['role' => DefaultOrganizationRoles::MANAGER]);

    $audit = Audit::query()
        ->where('auditable_type', OrganizationUser::class)
        ->where('auditable_id', $membership->id)
        ->where('event', 'updated')
        ->first();

    expect($audit)->not->toBeNull()
        ->and($audit->user_id)->toBe($owner->id)
        ->and($audit->old_values['role'])->toBe(DefaultOrganizationRoles::MEMBER)
        ->and($audit->new_values['role'])->toBe(DefaultOrganizationRoles::MANAGER);
});
