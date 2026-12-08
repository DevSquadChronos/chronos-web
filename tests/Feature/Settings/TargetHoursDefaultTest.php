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

test('a member saves and clears a personal default without changing company work hours', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $url          = route('targetHours.default.update', ['organization' => $organization->slug]);

    actingAs($member)->put($url, ['default_target_minutes' => 450])->assertSessionHasNoErrors();

    expect(OrganizationUser::query()->forMember($organization, $member)->firstOrFail()->default_target_minutes)->toBe(450)
        ->and($organization->fresh()->expectedWeeklyHours())->toBe(40.0);

    actingAs($member)->delete($url)->assertSessionHasNoErrors();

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

test('a member without a personal target follows their work hours rounded up to the half hour', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $organization->update(['expected_weekly_hours' => 42]);

    actingAs($member)->get(route('targetHours.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('defaultTargetMinutes', 510)
            ->where('hasPersonalDefault', false)
            ->where('weeklyHours', 42)
            ->where('workHoursMinutes', 510));

    $organization->users()->updateExistingPivot($member->id, ['expected_weekly_hours' => 36.5]);

    actingAs($member)->get(route('targetHours.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page->where('defaultTargetMinutes', 450));
});

test('a personal target stays when work hours change', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    actingAs($member)->put(route('targetHours.default.update', ['organization' => $organization->slug]), ['default_target_minutes' => 420])->assertSessionHasNoErrors();
    actingAs($owner)->put(route('workHours.members.update', ['organization' => $organization->slug, 'user' => $member->id]), ['expected_weekly_hours' => 20])->assertSessionHasNoErrors();

    actingAs($member)->get(route('targetHours.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('defaultTargetMinutes', 420)
            ->where('hasPersonalDefault', true)
            ->where('workHoursMinutes', 240));
});

test('a personal target equal to the work hours default still stays when work hours change', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $organization->update(['expected_weekly_hours' => 42]);

    actingAs($member)->put(route('targetHours.default.update', ['organization' => $organization->slug]), ['default_target_minutes' => 510])->assertSessionHasNoErrors();
    actingAs($owner)->put(route('workHours.update', ['organization' => $organization->slug]), ['expected_weekly_hours' => 45])->assertSessionHasNoErrors();

    actingAs($member)->get(route('targetHours.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('defaultTargetMinutes', 510)
            ->where('hasPersonalDefault', true)
            ->where('workHoursMinutes', 540));
});

test('following work hours clears the personal target and the default follows work hours again', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);
    $organization->update(['expected_weekly_hours' => 42]);

    actingAs($member)->put(route('targetHours.default.update', ['organization' => $organization->slug]), ['default_target_minutes' => 420])->assertSessionHasNoErrors();
    actingAs($member)->delete(route('targetHours.default.destroy', ['organization' => $organization->slug]))->assertSessionHasNoErrors();

    expect(OrganizationUser::query()->forMember($organization, $member)->firstOrFail()->default_target_minutes)->toBeNull();

    actingAs($owner)->put(route('workHours.update', ['organization' => $organization->slug]), ['expected_weekly_hours' => 45])->assertSessionHasNoErrors();

    actingAs($member)->get(route('targetHours.edit', ['organization' => $organization->slug]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('defaultTargetMinutes', 540)
            ->where('hasPersonalDefault', false));
});
