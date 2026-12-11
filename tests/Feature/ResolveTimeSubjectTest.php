<?php

declare(strict_types = 1);

use App\Actions\TimeEntries\ResolveTimeSubject;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

test('the actor is the subject when no member is requested', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $subject = app(ResolveTimeSubject::class)->handle($organization, $owner, null);

    expect($subject?->isSelf)->toBeTrue()
        ->and($subject?->member->id)->toBe($owner->id)
        ->and($subject?->projectIds)->toBeNull();
});

test('an admin resolves any member without a project restriction', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin     = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $subject = app(ResolveTimeSubject::class)->handle($organization, $admin, $developer->id);

    expect($subject?->isSelf)->toBeFalse()
        ->and($subject?->member->id)->toBe($developer->id)
        ->and($subject?->canWrite)->toBeTrue()
        ->and($subject?->projectIds)->toBeNull();
});

test('a manager resolves a project peer restricted to their own projects', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $peer    = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $project = editTimeProjectFor($organization, $manager);
    attachToProject($organization, $project, $peer);
    editTimeProjectFor($organization, $peer, 'Peer Only Project');

    $subject = app(ResolveTimeSubject::class)->handle($organization, $manager, $peer->id);

    expect($subject?->member->id)->toBe($peer->id)
        ->and($subject?->projectIds)->toBe([$project->id]);
});

test('a deactivated member resolves as read only', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $gone  = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->users()->updateExistingPivot($gone->id, ['deactivated_at' => now()]);

    $subject = app(ResolveTimeSubject::class)->handle($organization, $admin, $gone->id);

    expect($subject?->member->id)->toBe($gone->id)
        ->and($subject?->canWrite)->toBeFalse();
});

test('a member outside the actor reach does not resolve', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin    = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $outsider = User::factory()->withOrganization()->create();

    $resolveTimeSubject = app(ResolveTimeSubject::class);

    expect($resolveTimeSubject->handle($organization, $admin, $owner->id))->toBeNull()
        ->and($resolveTimeSubject->handle($organization, $admin, $outsider->id))->toBeNull();
});
