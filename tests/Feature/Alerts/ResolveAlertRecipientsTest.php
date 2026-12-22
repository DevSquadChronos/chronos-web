<?php

declare(strict_types = 1);

use App\Actions\Alerts\ResolveAlertRecipients;
use App\Enums\AlertRecipient;
use App\Models\Alert;
use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

/** @return array{App\Models\Organization, User, User, User, User} */
function recipientsFixture(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $otherManager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $admin        = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    $organization->run(function () use ($organization, $member, $manager, $otherManager): void {
        $shared = Project::factory()->create(['name' => 'Shared']);
        $other  = Project::factory()->create(['name' => 'Other']);

        foreach ([[$shared, $member], [$shared, $manager], [$other, $otherManager]] as [$project, $user]) {
            DB::table('project_user')->insert([
                'organization_id' => $organization->id,
                'project_id'      => $project->id,
                'user_id'         => $user->id,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
        }
    });

    return [$organization, $member, $manager, $otherManager, $admin];
}

function resolvedIds(App\Models\Organization $organization, Alert $alert, int $memberId): array
{
    return $organization->run(fn() => app(ResolveAlertRecipients::class)->handle($alert, $memberId)->sort()->values()->all());
}

test('resolves member, project managers sharing a project, and admins', function (): void {
    [$organization, $member, $manager, $otherManager, $admin] = recipientsFixture();

    $alert = $organization->run(fn() => Alert::factory()->notifying(
        AlertRecipient::Member,
        AlertRecipient::Manager,
        AlertRecipient::Admin,
    )->create());

    $ids = resolvedIds($organization, $alert, $member->id);

    expect($ids)->toBe(collect([$member->id, $manager->id, $admin->id])->sort()->values()->all())
        ->and($ids)->not->toContain($otherManager->id);
});

test('honors the alert recipients set', function (): void {
    [$organization, $member, $manager, , $admin] = recipientsFixture();

    $alert = $organization->run(fn() => Alert::factory()->notifying(AlertRecipient::Member)->create());

    expect(resolvedIds($organization, $alert, $member->id))->toBe([$member->id])
        ->and(resolvedIds($organization, $alert, $member->id))->not->toContain($manager->id)
        ->and(resolvedIds($organization, $alert, $member->id))->not->toContain($admin->id);
});

test('de-duplicates a member who is also an admin', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    $alert = $organization->run(fn() => Alert::factory()->notifying(
        AlertRecipient::Member,
        AlertRecipient::Admin,
    )->create());

    expect(resolvedIds($organization, $alert, $member->id))->toBe([$member->id]);
});

test('an alert limited to projects reaches only the managers the member shares those projects with', function (string $alertProject, bool $reachesManager): void {
    [$organization, $member, $manager] = recipientsFixture();

    $alert = $organization->run(fn() => Alert::factory()->notifying(AlertRecipient::Manager)->create([
        'project_ids' => [Project::query()->where('name', $alertProject)->value('id')],
    ]));

    expect(resolvedIds($organization, $alert, $member->id))->toBe($reachesManager ? [$manager->id] : []);
})->with([
    'a project the member is on'     => ['Shared', true],
    'a project the member is not on' => ['Other', false],
]);
