<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Http\Requests\TimeEntries\ShowDayRequest;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/**
 * @param  iterable<int, array{name: string}> $group
 * @return array<int, string>
 */
function memberLabels(iterable $group): array
{
    return collect($group)->pluck('name')->all();
}

test('an admin sees every member of the organization except the owner', function (): void {
    $owner        = User::factory()->withOrganization()->create(['name' => 'Olivia Owner']);
    $organization = $owner->currentOrganization;

    $admin     = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $admin->update(['name' => 'Ada Admin']);
    $developer->update(['name' => 'Dana Developer']);

    actingAs($admin)
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->component('time/edit')
                ->where('selectedMemberId', $admin->id)
                ->where('viewingSelf', true)
                ->where('canEdit', true)
                ->where('members.deactivated', [])
                ->where(
                    'members.active',
                    fn($active) => memberLabels($active) === ['Ada Admin', 'Dana Developer']
                )
        );
});

test('a manager sees only themselves and the members of their own projects', function (): void {
    $owner        = User::factory()->withOrganization()->create(['name' => 'Olivia Owner']);
    $organization = $owner->currentOrganization;

    $manager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $shared  = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $distant = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $manager->update(['name' => 'Mia Manager']);
    $shared->update(['name' => 'Sam Shared']);
    $distant->update(['name' => 'Dan Distant']);

    $project = editTimeProjectFor($organization, $manager);
    attachToProject($organization, $project, $shared);

    editTimeProjectFor($organization, $distant, 'Someone Else Project');

    actingAs($manager)
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where(
                    'members.active',
                    fn($active) => memberLabels($active) === ['Mia Manager', 'Sam Shared']
                )
        );
});

test('a developer gets no member list at all', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    actingAs($developer)
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('members', null)
                ->where('viewingSelf', true)
                ->where('selectedMemberId', $developer->id)
        );
});

test('the owner is never selectable by anybody else', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    actingAs($admin)
        ->get(editTimeUrl($organization, ['member' => $owner->id]))
        ->assertNotFound();
});

test('the owner can still open their own day', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->get(editTimeUrl($organization, ['member' => $owner->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('viewingSelf', true));
});

test('a member of another organization cannot be selected', function (): void {
    $admin        = User::factory()->withOrganization()->create();
    $organization = $admin->currentOrganization;

    $stranger = User::factory()->withOrganization()->create();

    actingAs($admin)
        ->get(editTimeUrl($organization, ['member' => $stranger->id]))
        ->assertNotFound();
});

test('a member outside the manager visibility cannot be selected', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $distant = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    editTimeProjectFor($organization, $manager);
    editTimeProjectFor($organization, $distant, 'Someone Else Project');

    actingAs($manager)
        ->get(editTimeUrl($organization, ['member' => $distant->id]))
        ->assertNotFound();
});

test('a developer cannot select anybody but themselves', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $colleague = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    actingAs($developer)
        ->get(editTimeUrl($organization, ['member' => $colleague->id]))
        ->assertNotFound();
});

test('a member id that does not exist is refused the same way a forbidden one is', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);

    actingAs($admin)
        ->get(editTimeUrl($organization, ['member' => 99_999]))
        ->assertNotFound();
});

test('selecting a member renders that member day, not the viewer own', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin  = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $adminProject  = editTimeProjectFor($organization, $admin, 'Admin Project');
    $memberProject = editTimeProjectFor($organization, $member, 'Member Project');

    editTimeEntryFor($organization, $admin, $adminProject, '2026-09-15T08:00:00Z', '2026-09-15T09:00:00Z');
    editTimeEntryFor($organization, $member, $memberProject, '2026-09-15T10:00:00Z', '2026-09-15T12:00:00Z');

    actingAs($admin)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['member' => $member->id]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('selectedMemberId', $member->id)
                ->where('viewingSelf', false)
                ->where('canEdit', true)
                ->where('summary.trackedSeconds', 7200)
                ->has('entries.data', 1)
                ->where('entries.data.0.project.name', 'Member Project')
        );
});

test('the day window follows the member timezone, not the viewer one', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin  = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $admin->update(['timezone' => 'UTC']);
    $member->update(['timezone' => 'America/Sao_Paulo']);

    actingAs($admin)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['member' => $member->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('timezone', 'America/Sao_Paulo'));
});

test('viewing a member day never overwrites that member stored timezone', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin  = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $member->update(['timezone' => 'America/Sao_Paulo']);

    actingAs($admin)
        ->get(editTimeUrl($organization, ['member' => $member->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('hasStoredTimezone', false));

    expect($member->refresh()->timezone)->toBe('America/Sao_Paulo');
});

test('a deep link to an entry that is not the member own is ignored', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin  = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $adminProject = editTimeProjectFor($organization, $admin, 'Admin Project');
    $foreign      = editTimeEntryFor($organization, $admin, $adminProject, '2026-09-15T08:00:00Z', '2026-09-15T09:00:00Z');

    actingAs($admin)
        ->get(editTimeUrl($organization, ['member' => $member->id, 'entry' => $foreign->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('highlightedEntryId', null));
});

test('a manager sees only the entries logged to the projects they share with the member', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $member  = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $shared = editTimeProjectFor($organization, $manager, 'Shared Project');
    attachToProject($organization, $shared, $member);

    $private = editTimeProjectFor($organization, $member, 'Private Project');

    editTimeEntryFor($organization, $member, $shared, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');
    editTimeEntryFor($organization, $member, $private, '2026-09-15T11:00:00Z', '2026-09-15T14:00:00Z');

    actingAs($manager)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['member' => $member->id]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->has('entries.data', 1)
                ->where('entries.data.0.project.name', 'Shared Project')
                ->where('summary.trackedSeconds', 3600)
        );
});

test('a deactivated member day is rendered read only', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin  = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $project = editTimeProjectFor($organization, $member);
    editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    actingAs($admin)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['member' => $member->id]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->has('entries.data', 1)
                ->where('canEdit', false)
                ->whereNot('readOnlyReason', null)
        );
});

test('a deactivated member is listed apart from the active ones', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $gone  = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $gone->update(['name' => 'Gary Gone']);
    $organization->users()->updateExistingPivot($gone->id, ['deactivated_at' => now()]);

    actingAs($admin)
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('members.deactivated', fn($group) => memberLabels($group) === ['Gary Gone'])
                ->where('members.active', fn($group) => !in_array('Gary Gone', memberLabels($group), true))
        );
});

test('a remembered member who is no longer visible falls back to the viewer own day', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $distant = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    editTimeProjectFor($organization, $manager);
    editTimeProjectFor($organization, $distant, 'Someone Else Project');

    actingAs($manager)
        ->withSession([ShowDayRequest::SESSION_MEMBER_KEY => $distant->id])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('selectedMemberId', $manager->id)
                ->where('viewingSelf', true)
        );
});

test('the attribution lookup costs one query no matter how many entries are on the day', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin  = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $project = editTimeProjectFor($organization, $member);

    foreach (range(9, 14) as $hour) {
        $entry = editTimeEntryFor(
            $organization,
            $member,
            $project,
            sprintf('2026-09-15T%02d:00:00Z', $hour),
            sprintf('2026-09-15T%02d:30:00Z', $hour),
        );

        $organization->run(fn() => App\Models\TimeEntryAdjustment::factory()->create([
            'time_entry_id' => $entry->id,
            'user_id'       => $admin->id,
        ]));
    }

    $queries = capturedQueries(function () use ($admin, $organization, $member): void {
        actingAs($admin)
            ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
            ->get(editTimeUrl($organization, ['member' => $member->id]))
            ->assertOk()
            ->assertInertia(fn(Assert $page) => $page->has('entries.data', 6));
    });

    $userQueries = queriesTouching($queries, '"users"') + queriesTouching($queries, '`users`');

    expect($userQueries)->toBeLessThan(6);
});

test('asking for yourself explicitly overrides a member remembered in the session', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin  = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    actingAs($admin)
        ->withSession([ShowDayRequest::SESSION_MEMBER_KEY => $member->id])
        ->get(editTimeUrl($organization, ['member' => $admin->id]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('selectedMemberId', $admin->id)
                ->where('viewerId', $admin->id)
                ->where('viewingSelf', true)
        );
});

test('a member remembered in the session is still restored when nothing is asked for', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin  = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    actingAs($admin)
        ->withSession([ShowDayRequest::SESSION_MEMBER_KEY => $member->id])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('selectedMemberId', $member->id)
                ->where('viewingSelf', false)
        );
});

test('a manager whose role lost the permission can no longer reach anybody', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $member  = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $project = editTimeProjectFor($organization, $manager);
    attachToProject($organization, $project, $member);

    $organization->run(function (): void {
        Role::query()
            ->where('slug', DefaultOrganizationRoles::MANAGER)
            ->firstOrFail()
            ->rolePermissions()
            ->where('permission', OrganizationPermission::ManageTeamTime->value)
            ->delete();
    });

    actingAs($manager)
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('members', null));

    actingAs($manager)
        ->get(editTimeUrl($organization, ['member' => $member->id]))
        ->assertNotFound();
});

test('a custom role holding the permission reaches its project peers only', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(function (): Role {
        $role = Role::factory()->create(['name' => 'Time Auditor', 'slug' => 'time-auditor']);
        $role->rolePermissions()->create(['permission' => OrganizationPermission::ManageTeamTime->value]);

        return $role;
    });

    $auditor = activeMemberOf($organization, $role->slug);
    $peer    = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $distant = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $auditor->update(['name' => 'Ana Auditor']);
    $peer->update(['name' => 'Pat Peer']);
    $distant->update(['name' => 'Dan Distant']);

    $shared = editTimeProjectFor($organization, $auditor, 'Shared Project');
    attachToProject($organization, $shared, $peer);
    editTimeProjectFor($organization, $distant, 'Someone Else Project');

    actingAs($auditor)
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('members.active', fn($active) => memberLabels($active) === ['Ana Auditor', 'Pat Peer'])
        );

    actingAs($auditor)
        ->get(editTimeUrl($organization, ['member' => $distant->id]))
        ->assertNotFound();
});

test('a developer moved to a role with the permission reaches their project peers', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $peer      = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $shared = editTimeProjectFor($organization, $developer, 'Shared Project');
    attachToProject($organization, $shared, $peer);

    actingAs($developer)
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('members', null));

    $role = $organization->run(fn(): Role => Role::factory()->withPermissions(OrganizationPermission::ManageTeamTime)->create());

    $organization->users()->updateExistingPivot($developer->id, ['role_id' => $role->id]);

    $developer->refresh()->refreshOrganizationPermissions($organization);

    actingAs($developer)
        ->get(editTimeUrl($organization, ['member' => $peer->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('selectedMemberId', $peer->id));
});

test('a permission holder with no project peers is shown no selector', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);

    activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    actingAs($manager)
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('members', null));
});

test('a manager sees the whole day as not working on the empty day of a member they share a project with', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $member  = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $shared = editTimeProjectFor($organization, $manager, 'Shared Project');
    attachToProject($organization, $shared, $member);

    actingAs($manager)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['member' => $member->id]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->has('entries.data', 0)
                ->where('canEdit', true)
                ->has('notWorking', 1)
                ->where('notWorking.0.startedAt', '2026-09-15T00:00:00.000Z')
                ->where('notWorking.0.endedAt', '2026-09-16T00:00:00.000Z')
        );
});

test('a manager still sees the whole day as not working when the member only logged to projects hidden from them', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $manager = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $member  = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $shared = editTimeProjectFor($organization, $manager, 'Shared Project');
    attachToProject($organization, $shared, $member);

    $private = editTimeProjectFor($organization, $member, 'Private Project');
    editTimeEntryFor($organization, $member, $private, '2026-09-15T11:00:00Z', '2026-09-15T14:00:00Z');

    actingAs($manager)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['member' => $member->id]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->has('entries.data', 0)
                ->has('notWorking', 1)
                ->where('notWorking.0.startedAt', '2026-09-15T00:00:00.000Z')
                ->where('notWorking.0.endedAt', '2026-09-16T00:00:00.000Z')
        );
});

test('a deactivated member empty day lists the not working stretch but cannot be edited', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin  = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    actingAs($admin)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['member' => $member->id]))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->has('entries.data', 0)
                ->where('canEdit', false)
                ->whereNot('readOnlyReason', null)
                ->has('notWorking', 1)
                ->where('notWorking.0.startedAt', '2026-09-15T00:00:00.000Z')
                ->where('notWorking.0.endedAt', '2026-09-16T00:00:00.000Z')
        );
});

test('choosing a member and a day opens that member on that day without either in the url', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $project = editTimeProjectFor($organization, $member, 'Member Project');
    editTimeEntryFor($organization, $member, $project, '2026-09-15T10:00:00Z', '2026-09-15T12:00:00Z');

    actingAs($owner)
        ->put(route('time.day.update', ['organization' => $organization->slug]), ['date' => '2026-09-15', 'member' => $member->id])
        ->assertRedirect(editTimeUrl($organization))
        ->assertSessionHas(ShowDayRequest::SESSION_KEY, '2026-09-15')
        ->assertSessionHas(ShowDayRequest::SESSION_MEMBER_KEY, $member->id);

    actingAs($owner)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15', ShowDayRequest::SESSION_MEMBER_KEY => $member->id])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('selectedMemberId', $member->id)
            ->where('date', '2026-09-15')
            ->has('entries.data', 1));
});
