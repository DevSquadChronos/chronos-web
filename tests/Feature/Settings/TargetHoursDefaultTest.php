<?php

declare(strict_types = 1);

use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('every active member sees their own standard default', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    actingAs($member)->get(route('targetHours.edit', ['organization' => $organization->slug]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('organization-settings/target-hours')
            ->where('defaultTargetMinutes', 480)
            ->missing('members'));
});

test('a member saves and restores a personal default without changing company work hours', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $url          = route('targetHours.default.update', ['organization' => $organization->slug]);

    actingAs($member)->put($url, ['default_target_minutes' => 450])->assertSessionHasNoErrors();

    expect(OrganizationUser::query()->forMember($organization, $member)->firstOrFail()->default_target_minutes)->toBe(450)
        ->and($organization->fresh()->expectedWeeklyHours())->toBe(40.0);

    actingAs($member)->put($url, ['default_target_minutes' => 480])->assertSessionHasNoErrors();

    expect(OrganizationUser::query()->forMember($organization, $member)->firstOrFail()->default_target_minutes)->toBeNull();
});

test('default target rejects invalid values and retains the saved value', function (mixed $minutes): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $url          = route('targetHours.default.update', ['organization' => $organization->slug]);

    actingAs($owner)->put($url, ['default_target_minutes' => 450])->assertSessionHasNoErrors();
    actingAs($owner)->put($url, ['default_target_minutes' => $minutes])->assertSessionHasErrors('default_target_minutes');

    expect(OrganizationUser::query()->forMember($organization, $owner)->firstOrFail()->default_target_minutes)->toBe(450);
})->with([null, 0, 45, 721, 90.5, 'seven']);
