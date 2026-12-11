<?php

declare(strict_types = 1);

use App\Actions\TimeEntries\ResolveVisibleMembers;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

test('the owner sees every member including themselves', function (): void {
    $owner        = User::factory()->withOrganization()->create(['name' => 'Olivia Owner']);
    $organization = $owner->currentOrganization;

    activeMemberOf($organization, DefaultOrganizationRoles::ADMIN)->update(['name' => 'Ada Admin']);
    activeMemberOf($organization, DefaultOrganizationRoles::MEMBER)->update(['name' => 'Dana Developer']);

    $visible = app(ResolveVisibleMembers::class)->handle($organization, $owner);

    expect($visible?->pluck('name')->all())->toBe(['Ada Admin', 'Dana Developer', 'Olivia Owner']);
});

test('an admin sees every member except the owner', function (): void {
    $owner        = User::factory()->withOrganization()->create(['name' => 'Olivia Owner']);
    $organization = $owner->currentOrganization;

    $admin = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $admin->update(['name' => 'Ada Admin']);
    activeMemberOf($organization, DefaultOrganizationRoles::MEMBER)->update(['name' => 'Dana Developer']);

    $visible = app(ResolveVisibleMembers::class)->handle($organization, $admin);

    expect($visible?->pluck('name')->all())->toBe(['Ada Admin', 'Dana Developer']);
});

test('a manager sees only themselves and their project peers', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $peer    = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $distant = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $project = editTimeProjectFor($organization, $manager);
    attachToProject($organization, $project, $peer);
    attachToProject($organization, $project, $owner);
    editTimeProjectFor($organization, $distant, 'Someone Else Project');

    $visible = app(ResolveVisibleMembers::class)->handle($organization, $manager);

    expect($visible?->pluck('id')->sort()->values()->all())
        ->toBe(collect([$manager->id, $peer->id])->sort()->values()->all());
});

test('a manager without project peers sees nobody', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    editTimeProjectFor($organization, $manager);

    expect(app(ResolveVisibleMembers::class)->handle($organization, $manager))->toBeNull();
});

test('a member without the manage team time permission sees nobody', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $peer      = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $project = editTimeProjectFor($organization, $developer);
    attachToProject($organization, $project, $peer);

    expect(app(ResolveVisibleMembers::class)->handle($organization, $developer))->toBeNull();
});
