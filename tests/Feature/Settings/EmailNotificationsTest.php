<?php

declare(strict_types = 1);

use App\Models\MemberPreference;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\patch;

test('the weekly team summary can be turned off and back on', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::ADMIN)->create();

    actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('email-notifications.update'), ['weekly_team_summary_enabled' => false])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->preferences()->firstOrFail()->weekly_team_summary_enabled)->toBeFalse();

    actingAs($user)->patch(route('email-notifications.update'), ['weekly_team_summary_enabled' => true]);

    expect($user->preferences()->firstOrFail()->weekly_team_summary_enabled)->toBeTrue();
});

test('saving the default value does not create a preferences row', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::ADMIN)->create();

    actingAs($user)->patch(route('email-notifications.update'), ['weekly_team_summary_enabled' => true])->assertSessionHasNoErrors();

    expect(MemberPreference::query()->where('user_id', $user->id)->exists())->toBeFalse();
});

test('only the signed-in user\'s own preference changes', function (): void {
    $user  = User::factory()->withOrganization(role: DefaultOrganizationRoles::ADMIN)->create();
    $other = User::factory()->withOrganization(role: DefaultOrganizationRoles::ADMIN)->create();

    actingAs($user)->patch(route('email-notifications.update'), ['weekly_team_summary_enabled' => false, 'user_id' => $other->id]);

    expect(MemberPreference::query()->where('user_id', $other->id)->exists())->toBeFalse()
        ->and($user->preferences()->firstOrFail()->weekly_team_summary_enabled)->toBeFalse();
});

test('the value must be a boolean', function (mixed $value): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::ADMIN)->create();

    actingAs($user)
        ->patch(route('email-notifications.update'), $value === null ? [] : ['weekly_team_summary_enabled' => $value])
        ->assertSessionHasErrors('weekly_team_summary_enabled');
})->with([null, 'sometimes', 2]);

test('guests are sent to sign in', function (): void {
    patch(route('email-notifications.update'), ['weekly_team_summary_enabled' => false])->assertRedirect(route('login'));
});

test('the profile page offers the switch to people who can receive the summary', function (string $role, bool $canReceive): void {
    $user = User::factory()->withOrganization(role: $role)->create();

    actingAs($user)
        ->get(route('profile.edit'))
        ->assertInertia(fn(Assert $page) => $page
            ->where('canReceiveWeeklyTeamSummary', $canReceive)
            ->where('weeklyTeamSummaryEnabled', true));
})->with([
    'owner'   => [DefaultOrganizationRoles::OWNER, true],
    'admin'   => [DefaultOrganizationRoles::ADMIN, true],
    'manager' => [DefaultOrganizationRoles::MANAGER, true],
    'member'  => [DefaultOrganizationRoles::MEMBER, false],
]);

test('the profile page reflects a saved opt-out', function (): void {
    $user = User::factory()->withOrganization(role: DefaultOrganizationRoles::ADMIN)->create();
    MemberPreference::factory()->weeklyTeamSummaryDisabled()->create(['user_id' => $user->id]);

    actingAs($user)
        ->get(route('profile.edit'))
        ->assertInertia(fn(Assert $page) => $page->where('weeklyTeamSummaryEnabled', false));
});
