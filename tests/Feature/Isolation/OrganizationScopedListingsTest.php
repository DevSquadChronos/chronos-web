<?php

declare(strict_types = 1);

use App\Models\Alert;
use App\Models\GitRemoteEvent;
use App\Models\OrganizationInvitation;
use App\Models\Project;
use App\Models\Role;
use App\Models\SuspiciousActivityEvent;
use App\Models\Task;
use App\Models\TaskTemplate;
use App\Models\UsbDeviceEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

test('listings only show the current organization records', function (): void {
    $currentOwner        = User::factory()->withOrganization()->create();
    $currentOrganization = $currentOwner->currentOrganization;

    $foreignOwner        = User::factory()->withOrganization()->create();
    $foreignOrganization = $foreignOwner->currentOrganization;

    $currentOrganization->run(function () use ($currentOwner): void {
        Project::factory()->create(['name' => 'Current organization project']);
        TaskTemplate::factory()->create(['name' => 'Current organization template']);
        Role::factory()->create(['name' => 'Current organization role']);
        OrganizationInvitation::factory()->create(['email' => 'current@example.com', 'invited_by' => $currentOwner->id]);
    });

    $foreignRoleNames = $foreignOrganization->run(function () use ($foreignOwner) {
        Project::factory()->count(3)->create();
        TaskTemplate::factory()->count(3)->create();
        $roles = Role::factory()->count(3)->create();
        OrganizationInvitation::factory()->count(3)->create(['invited_by' => $foreignOwner->id]);

        return $roles->pluck('name');
    });
    activeMemberOf($foreignOrganization);

    actingAs($currentOwner)
        ->get(route('projects.index', ['organization' => $currentOrganization->slug]))
        ->assertInertia(fn($page) => $page->has('projects.data', 1)->where('projects.data.0.name', 'Current organization project'));

    actingAs($currentOwner)
        ->get(route('task-templates.index', ['organization' => $currentOrganization->slug]))
        ->assertInertia(fn($page) => $page->has('taskTemplates.data', 1)->where('taskTemplates.data.0.name', 'Current organization template'));

    actingAs($currentOwner)
        ->get(route('roles.index', ['organization' => $currentOrganization->slug]))
        ->assertInertia(fn($page) => $page->where('roles', function ($roles) use ($foreignRoleNames) {
            $labels = collect($roles)->pluck('label');

            return $labels->contains('Current organization role') && $labels->intersect($foreignRoleNames)->isEmpty();
        }));

    actingAs($currentOwner)
        ->get(route('members.index', ['organization' => $currentOrganization->slug]))
        ->assertInertia(fn($page) => $page
            ->has('members.data', 1)
            ->where('members.data.0.id', $currentOwner->id)
            ->has('pendingInvitations.data', 1)
            ->where('pendingInvitations.data.0.email', 'current@example.com'));
});

test('the desktop api only returns tasks of the organization in the url, for a member of two organizations', function (): void {
    $member = User::factory()->create();

    $currentOrganization = User::factory()->withOrganization()->create()->currentOrganization;
    $foreignOrganization = User::factory()->withOrganization()->create()->currentOrganization;

    foreach ([$currentOrganization, $foreignOrganization] as $organization) {
        $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    }

    $currentOrganizationTask = $currentOrganization->run(function () use ($currentOrganization, $member) {
        $project = Project::factory()->create();
        attachToProject($currentOrganization, $project, $member);

        return Task::factory()->create(['project_id' => $project->id]);
    });

    $foreignOrganization->run(function () use ($foreignOrganization, $member): void {
        $project = Project::factory()->create();
        attachToProject($foreignOrganization, $project, $member);
        Task::factory()->count(2)->create(['project_id' => $project->id]);
    });

    getJson(route('api.organizations.tasks.index', ['organization' => $currentOrganization->slug]), tokenHeaderFor($member))
        ->assertOk()
        ->assertJsonCount(1, 'tasks')
        ->assertJsonPath('tasks.0.id', $currentOrganizationTask->id);
});

test('the desktop project list only returns projects of the organization in the url, for a member of two organizations', function (): void {
    $member = User::factory()->create();

    $currentOrganization = User::factory()->withOrganization()->create()->currentOrganization;
    $foreignOrganization = User::factory()->withOrganization()->create()->currentOrganization;

    foreach ([$currentOrganization, $foreignOrganization] as $organization) {
        $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    }

    $currentOrganizationProject = $currentOrganization->run(fn(): Project => Project::factory()->create());
    attachToProject($currentOrganization, $currentOrganizationProject, $member);

    $foreignOrganizationProject = $foreignOrganization->run(fn(): Project => Project::factory()->create());
    attachToProject($foreignOrganization, $foreignOrganizationProject, $member);

    getJson(route('api.organizations.projects.index', ['organization' => $currentOrganization->slug]), tokenHeaderFor($member))
        ->assertOk()
        ->assertJsonCount(1, 'projects')
        ->assertJsonPath('projects.0.id', $currentOrganizationProject->id);
});

test('the desktop organization list returns each organization with the member role slug', function (): void {
    $member = User::factory()->create();

    $managedOrganization = User::factory()->withOrganization('Alpha')->create()->currentOrganization;
    $memberOrganization  = User::factory()->withOrganization('Beta')->create()->currentOrganization;

    $managedOrganization->users()->attach($member, ['role_id' => $managedOrganization->roleIdFor(DefaultOrganizationRoles::MANAGER)]);
    $memberOrganization->users()->attach($member, ['role_id' => $memberOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    getJson(route('api.organizations.index'), tokenHeaderFor($member))
        ->assertOk()
        ->assertJsonCount(2, 'organizations')
        ->assertJsonPath('organizations.0.slug', $managedOrganization->slug)
        ->assertJsonPath('organizations.0.role', DefaultOrganizationRoles::MANAGER)
        ->assertJsonPath('organizations.1.role', DefaultOrganizationRoles::MEMBER);
});

test('the usb devices list of a member of two organizations only shows the current organization events', function (): void {
    $currentOwner        = User::factory()->withOrganization()->create();
    $currentOrganization = $currentOwner->currentOrganization;
    $foreignOrganization = User::factory()->withOrganization()->create()->currentOrganization;
    $member              = activeMemberOf($currentOrganization);

    $foreignOrganization->users()->attach($member, ['role_id' => $foreignOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $currentOrganizationEvent = $currentOrganization->run(fn(): UsbDeviceEvent => UsbDeviceEvent::factory()->by($member)->create());
    $foreignOrganization->run(fn() => UsbDeviceEvent::factory()->by($member)->count(2)->create());

    $url = route('members.show', ['organization' => $currentOrganization->slug, 'user' => $member->id]);

    actingAs($currentOwner);

    $inertiaVersion = $this->get($url)->viewData('page')['version'];

    $usbDeviceEvents = $this->get($url, [
        'X-Inertia-Version'           => $inertiaVersion,
        'X-Inertia-Partial-Component' => 'members/show',
        'X-Inertia-Partial-Data'      => 'usbDeviceEvents',
    ])->viewData('page')['props']['usbDeviceEvents'];

    expect(collect($usbDeviceEvents['data'])->pluck('id')->all())->toBe([$currentOrganizationEvent->id]);
});

test('the alerts list only shows and counts the current organization alerts', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $a     = $owner->currentOrganization;

    $b = User::factory()->withOrganization()->create()->currentOrganization;

    $a->run(fn() => Alert::factory()->create(['name' => 'Own alert']));
    $b->run(fn() => Alert::factory()->count(3)->paused()->create());

    actingAs($owner)
        ->get(alertsUrl($a))
        ->assertInertia(fn($page) => $page
            ->has('alerts.data', 1)
            ->where('alerts.data.0.name', 'Own alert')
            ->where('counts', ['all' => 1, 'active' => 1, 'paused' => 0]));
});

test('the alerts search never matches another organization alerts', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $a     = $owner->currentOrganization;

    $b = User::factory()->withOrganization()->create()->currentOrganization;

    $a->run(fn() => Alert::factory()->create(['name' => 'Hourly check-in']));
    $b->run(fn() => Alert::factory()->create(['name' => 'Foreign estimate']));

    actingAs($owner)
        ->get(alertsUrl($a, ['search' => 'Foreign']))
        ->assertInertia(fn($page) => $page->has('alerts.data', 0));
});

test('the git remotes list of a member of two organizations only shows the current organization events', function (): void {
    $currentOwner        = User::factory()->withOrganization()->create();
    $currentOrganization = $currentOwner->currentOrganization;
    $foreignOrganization = User::factory()->withOrganization()->create()->currentOrganization;
    $member              = activeMemberOf($currentOrganization);

    $foreignOrganization->users()->attach($member, ['role_id' => $foreignOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $currentOrganizationEvent = $currentOrganization->run(fn(): GitRemoteEvent => GitRemoteEvent::factory()->by($member)->create());
    $foreignOrganization->run(fn() => GitRemoteEvent::factory()->by($member)->count(2)->create());

    $url = route('members.show', ['organization' => $currentOrganization->slug, 'user' => $member->id]);

    actingAs($currentOwner);

    $inertiaVersion = $this->get($url)->viewData('page')['version'];

    $gitRemoteEvents = $this->get($url, [
        'X-Inertia-Version'           => $inertiaVersion,
        'X-Inertia-Partial-Component' => 'members/show',
        'X-Inertia-Partial-Data'      => 'gitRemoteEvents',
    ])->viewData('page')['props']['gitRemoteEvents'];

    expect(collect($gitRemoteEvents['data'])->pluck('id')->all())->toBe([$currentOrganizationEvent->id]);
});

test('the projects list ignores product managers and tasks of another organization', function (): void {
    $currentOwner        = User::factory()->withOrganization()->create();
    $currentOrganization = $currentOwner->currentOrganization;
    $foreignOrganization = User::factory()->withOrganization()->create()->currentOrganization;

    $foreignManager = activeMemberOf($foreignOrganization, DefaultOrganizationRoles::MANAGER);

    $currentOrganization->run(function () use ($currentOrganization): void {
        $project = Project::factory()->create(['name' => 'Current organization project']);
        Task::factory()->count(2)->create(['project_id' => $project->id]);
        attachToProject($currentOrganization, $project, activeMemberOf($currentOrganization));
    });

    $foreignOrganization->run(function () use ($foreignOrganization, $foreignManager): void {
        $project = Project::factory()->create();
        Task::factory()->count(3)->completed()->create(['project_id' => $project->id]);
        attachToProject($foreignOrganization, $project, $foreignManager);
    });

    actingAs($currentOwner)
        ->get(route('projects.index', ['organization' => $currentOrganization->slug, 'manager' => $foreignManager->id]))
        ->assertInertia(fn($page) => $page
            ->where('filters.manager', null)
            ->has('projects.data', 1)
            ->where('projects.data.0.managers', [])
            ->where('projects.data.0.taskCount', 2)
            ->where('projects.data.0.doneTaskCount', 0)
            ->where('managerOptions', []));
});

test('the security page only lists and counts the current organization events', function (): void {
    $owner           = User::factory()->withOrganization()->create();
    $ownOrganization = $owner->currentOrganization;

    $otherOrganization = User::factory()->withOrganization()->create()->currentOrganization;

    $own = $ownOrganization->run(fn() => SuspiciousActivityEvent::factory()->externalDevice()->at(now()->subHour())->create());
    $otherOrganization->run(fn() => SuspiciousActivityEvent::factory()->count(3)->externalDevice()->at(now()->subHour())->create());

    actingAs($owner)
        ->get(route('security.index', ['organization' => $ownOrganization->slug]))
        ->assertInertia(fn($page) => $page
            ->has('events.data', 1)
            ->where('events.data.0.id', $own->id)
            ->where('typeCounts.all', 1)
            ->where('summary.open', 1)
            ->where('people', [['value' => (string) $own->user_id, 'label' => $own->user->name]]));
});

test('the security export never includes another organization events', function (): void {
    $owner           = User::factory()->withOrganization()->create();
    $ownOrganization = $owner->currentOrganization;

    $otherOrganization = User::factory()->withOrganization()->create()->currentOrganization;

    $ownOrganization->run(fn() => SuspiciousActivityEvent::factory()->externalDevice()->subject('OWN-DRIVE')->at(now()->subHour())->create());
    $otherOrganization->run(fn() => SuspiciousActivityEvent::factory()->count(3)->externalDevice()->subject('FOREIGN-DRIVE')->at(now()->subHour())->create());

    $content = actingAs($owner)
        ->get(route('security.export', ['organization' => $ownOrganization->slug]))
        ->assertOk()
        ->streamedContent();

    expect($content)->toContain('OWN-DRIVE')
        ->and($content)->not->toContain('FOREIGN-DRIVE');
});
