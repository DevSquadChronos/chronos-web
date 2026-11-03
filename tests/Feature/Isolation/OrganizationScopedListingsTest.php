<?php

declare(strict_types = 1);

use App\Models\GitRemoteEvent;
use App\Models\OrganizationInvitation;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskTemplate;
use App\Models\UsbDeviceEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;

test('listings only show the current organization records', function () {
    $owner = User::factory()->withOrganization()->create();
    $a     = $owner->currentOrganization;

    $otherOwner = User::factory()->withOrganization()->create();
    $b          = $otherOwner->currentOrganization;

    $a->run(function () use ($owner) {
        Project::factory()->create(['name' => 'Own project']);
        TaskTemplate::factory()->create(['name' => 'Own template']);
        Role::factory()->create(['name' => 'Own role']);
        OrganizationInvitation::factory()->create(['email' => 'own@example.com', 'invited_by' => $owner->id]);
    });

    $otherRoleNames = $b->run(function () use ($otherOwner) {
        Project::factory()->count(3)->create();
        TaskTemplate::factory()->count(3)->create();
        $roles = Role::factory()->count(3)->create();
        OrganizationInvitation::factory()->count(3)->create(['invited_by' => $otherOwner->id]);

        return $roles->pluck('name');
    });
    activeMemberOf($b);

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $a->slug]))
        ->assertInertia(fn($page) => $page->has('projects.data', 1)->where('projects.data.0.name', 'Own project'));

    actingAs($owner)
        ->get(route('task-templates.index', ['organization' => $a->slug]))
        ->assertInertia(fn($page) => $page->has('taskTemplates.data', 1)->where('taskTemplates.data.0.name', 'Own template'));

    actingAs($owner)
        ->get(route('roles.index', ['organization' => $a->slug]))
        ->assertInertia(fn($page) => $page->where('roles', function ($roles) use ($otherRoleNames) {
            $labels = collect($roles)->pluck('label');

            return $labels->contains('Own role') && $labels->intersect($otherRoleNames)->isEmpty();
        }));

    actingAs($owner)
        ->get(route('members.index', ['organization' => $a->slug]))
        ->assertInertia(fn($page) => $page
            ->has('members.data', 1)
            ->where('members.data.0.id', $owner->id)
            ->has('pendingInvitations.data', 1)
            ->where('pendingInvitations.data.0.email', 'own@example.com'));
});

test('the desktop api only returns tasks of the organization in the url, for a member of two organizations', function () {
    $member = User::factory()->create();

    $a = User::factory()->withOrganization()->create()->currentOrganization;
    $b = User::factory()->withOrganization()->create()->currentOrganization;

    foreach ([$a, $b] as $organization) {
        $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    }

    $ownTask = $a->run(function () use ($a, $member) {
        $project = Project::factory()->create();
        attachToProject($a, $project, $member);

        return Task::factory()->create(['project_id' => $project->id]);
    });

    $b->run(function () use ($b, $member) {
        $project = Project::factory()->create();
        attachToProject($b, $project, $member);
        Task::factory()->count(2)->create(['project_id' => $project->id]);
    });

    getJson(route('api.organizations.tasks.index', ['organization' => $a->slug]), tokenHeaderFor($member))
        ->assertOk()
        ->assertJsonCount(1, 'tasks')
        ->assertJsonPath('tasks.0.id', $ownTask->id);
});

test('the desktop project list only returns projects of the organization in the url, for a member of two organizations', function () {
    $member = User::factory()->create();

    $a = User::factory()->withOrganization()->create()->currentOrganization;
    $b = User::factory()->withOrganization()->create()->currentOrganization;

    foreach ([$a, $b] as $organization) {
        $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    }

    $ownProject = $a->run(fn(): Project => Project::factory()->create());
    attachToProject($a, $ownProject, $member);

    $otherProject = $b->run(fn(): Project => Project::factory()->create());
    attachToProject($b, $otherProject, $member);

    getJson(route('api.organizations.projects.index', ['organization' => $a->slug]), tokenHeaderFor($member))
        ->assertOk()
        ->assertJsonCount(1, 'projects')
        ->assertJsonPath('projects.0.id', $ownProject->id);
});

test('the desktop organization list returns each organization with the member role slug', function () {
    $member = User::factory()->create();

    $a = User::factory()->withOrganization('Alpha')->create()->currentOrganization;
    $b = User::factory()->withOrganization('Beta')->create()->currentOrganization;

    $a->users()->attach($member, ['role_id' => $a->roleIdFor(DefaultOrganizationRoles::MANAGER)]);
    $b->users()->attach($member, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    getJson(route('api.organizations.index'), tokenHeaderFor($member))
        ->assertOk()
        ->assertJsonCount(2, 'organizations')
        ->assertJsonPath('organizations.0.slug', $a->slug)
        ->assertJsonPath('organizations.0.role', DefaultOrganizationRoles::MANAGER)
        ->assertJsonPath('organizations.1.role', DefaultOrganizationRoles::MEMBER);
});

test('the usb devices list of a member of two organizations only shows the current organization events', function () {
    $owner  = User::factory()->withOrganization()->create();
    $a      = $owner->currentOrganization;
    $b      = User::factory()->withOrganization()->create()->currentOrganization;
    $member = activeMemberOf($a);

    $b->users()->attach($member, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $own = $a->run(fn(): UsbDeviceEvent => UsbDeviceEvent::factory()->by($member)->create());
    $b->run(fn() => UsbDeviceEvent::factory()->by($member)->count(2)->create());

    $url = route('members.show', ['organization' => $a->slug, 'user' => $member->id]);

    actingAs($owner);

    $version = $this->get($url)->viewData('page')['version'];

    $events = $this->get($url, [
        'X-Inertia-Version'           => $version,
        'X-Inertia-Partial-Component' => 'members/show',
        'X-Inertia-Partial-Data'      => 'usbDeviceEvents',
    ])->viewData('page')['props']['usbDeviceEvents'];

    expect(collect($events['data'])->pluck('id')->all())->toBe([$own->id]);
});

test('the git remotes list of a member of two organizations only shows the current organization events', function () {
    $owner  = User::factory()->withOrganization()->create();
    $a      = $owner->currentOrganization;
    $b      = User::factory()->withOrganization()->create()->currentOrganization;
    $member = activeMemberOf($a);

    $b->users()->attach($member, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $own = $a->run(fn(): GitRemoteEvent => GitRemoteEvent::factory()->by($member)->create());
    $b->run(fn() => GitRemoteEvent::factory()->by($member)->count(2)->create());

    $url = route('members.show', ['organization' => $a->slug, 'user' => $member->id]);

    actingAs($owner);

    $version = $this->get($url)->viewData('page')['version'];

    $events = $this->get($url, [
        'X-Inertia-Version'           => $version,
        'X-Inertia-Partial-Component' => 'members/show',
        'X-Inertia-Partial-Data'      => 'gitRemoteEvents',
    ])->viewData('page')['props']['gitRemoteEvents'];

    expect(collect($events['data'])->pluck('id')->all())->toBe([$own->id]);
});

test('the projects list ignores product managers and tasks of another organization', function () {
    $owner = User::factory()->withOrganization()->create();
    $a     = $owner->currentOrganization;
    $b     = User::factory()->withOrganization()->create()->currentOrganization;

    $otherManager = activeMemberOf($b, DefaultOrganizationRoles::MANAGER);

    $a->run(function () use ($a) {
        $project = Project::factory()->create(['name' => 'Own project']);
        Task::factory()->count(2)->create(['project_id' => $project->id]);
        attachToProject($a, $project, activeMemberOf($a));
    });

    $b->run(function () use ($b, $otherManager) {
        $project = Project::factory()->create();
        Task::factory()->count(3)->completed()->create(['project_id' => $project->id]);
        attachToProject($b, $project, $otherManager);
    });

    actingAs($owner)
        ->get(route('projects.index', ['organization' => $a->slug, 'manager' => $otherManager->id]))
        ->assertInertia(fn($page) => $page
            ->where('filters.manager', null)
            ->has('projects.data', 1)
            ->where('projects.data.0.managers', [])
            ->where('projects.data.0.taskCount', 2)
            ->where('projects.data.0.doneTaskCount', 0)
            ->where('managerOptions', []));
});
