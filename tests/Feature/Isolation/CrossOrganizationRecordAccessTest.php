<?php

declare(strict_types = 1);

use App\Models\Alert;
use App\Models\Organization;
use App\Models\OrganizationAllowedDomain;
use App\Models\OrganizationInvitation;
use App\Models\Project;
use App\Models\Role;
use App\Models\SuspiciousActivityEvent;
use App\Models\Task;
use App\Models\TaskTemplate;
use App\Models\Timebox;
use App\Models\TimeEntry;
use App\Models\UsbDeviceEvent;
use App\Models\UsbVolumeFile;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

/**
 * Seeds an organization with one record of every kind a route can bind.
 *
 * @return array{organization: Organization, member: User, alert: Alert, project: Project, task: Task, role: Role, taskTemplate: TaskTemplate, timeEntry: TimeEntry, invitation: OrganizationInvitation, allowedDomain: OrganizationAllowedDomain, securityEvent: SuspiciousActivityEvent}
 */
function organizationWithRecords(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $member       = activeMemberOf($organization);

    return $organization->run(function () use ($organization, $owner, $member) {
        $project = Project::factory()->create();
        attachToProject($organization, $project, $member);

        return [
            'organization'  => $organization,
            'member'        => $member,
            'alert'         => Alert::factory()->create(),
            'project'       => $project,
            'task'          => Task::factory()->create(['project_id' => $project->id]),
            'role'          => Role::factory()->create(),
            'taskTemplate'  => TaskTemplate::factory()->create(),
            'timeEntry'     => TimeEntry::factory()->forProject($project)->forUser($member->id)->create(),
            'invitation'    => OrganizationInvitation::factory()->create(['invited_by' => $owner->id]),
            'allowedDomain' => OrganizationAllowedDomain::factory()->create(),
            'securityEvent' => SuspiciousActivityEvent::factory()->create(),
        ];
    });
}

/**
 * Every route that binds an organization record, with the other organization's
 * record ids plugged in.
 *
 * @return array<string, array{0: string, 1: Closure(array<string, mixed>, Organization): string, 2?: array<string, mixed>}>
 */
dataset('routes bound to another organization record', [
    'projects.show'                    => ['get', fn(array $b, Organization $a) => route('projects.show', ['organization' => $a->slug, 'project' => $b['project']->id])],
    'projects.update'                  => ['put', fn(array $b, Organization $a) => route('projects.update', ['organization' => $a->slug, 'project' => $b['project']->id])],
    'projects.archive'                 => ['post', fn(array $b, Organization $a) => route('projects.archive', ['organization' => $a->slug, 'project' => $b['project']->id])],
    'projects.restore'                 => ['post', fn(array $b, Organization $a) => route('projects.restore', ['organization' => $a->slug, 'project' => $b['project']->id])],
    'projects.members.store'           => ['post', fn(array $b, Organization $a) => route('projects.members.store', ['organization' => $a->slug, 'project' => $b['project']->id])],
    'projects.members.destroy'         => ['delete', fn(array $b, Organization $a) => route('projects.members.destroy', ['organization' => $a->slug, 'project' => $b['project']->id, 'user' => $b['member']->id])],
    'projects.tasks.store'             => ['post', fn(array $b, Organization $a) => route('projects.tasks.store', ['organization' => $a->slug, 'project' => $b['project']->id])],
    'projects.tasks.storeFromTemplate' => ['post', fn(array $b, Organization $a) => route('projects.tasks.storeFromTemplate', ['organization' => $a->slug, 'project' => $b['project']->id])],
    'projects.tasks.update'            => ['put', fn(array $b, Organization $a) => route('projects.tasks.update', ['organization' => $a->slug, 'project' => $b['project']->id, 'task' => $b['task']->id])],
    'projects.tasks.destroy'           => ['delete', fn(array $b, Organization $a) => route('projects.tasks.destroy', ['organization' => $a->slug, 'project' => $b['project']->id, 'task' => $b['task']->id])],
    'roles.update'                     => ['patch', fn(array $b, Organization $a) => route('roles.update', ['organization' => $a->slug, 'role' => $b['role']->id])],
    'roles.destroy'                    => ['delete', fn(array $b, Organization $a) => route('roles.destroy', ['organization' => $a->slug, 'role' => $b['role']->id])],
    'roles.permissions.update'         => ['patch', fn(array $b, Organization $a) => route('roles.permissions.update', ['organization' => $a->slug, 'role' => $b['role']->id])],
    'monitoring.roles.update'          => ['put', fn(array $b, Organization $a) => route('monitoring.roles.update', ['organization' => $a->slug, 'role' => $b['role']->id]), ['screenshot_capture' => null, 'blur_screenshots' => null, 'screenshot_interval_minutes' => null, 'idle_reminder_minutes' => null, 'usb_monitoring' => null, 'git_remote_monitoring' => null]],
    'monitoring.roles.destroy'         => ['delete', fn(array $b, Organization $a) => route('monitoring.roles.destroy', ['organization' => $a->slug, 'role' => $b['role']->id])],
    'monitoring.members.update'        => ['put', fn(array $b, Organization $a) => route('monitoring.members.update', ['organization' => $a->slug, 'user' => $b['member']->id]), ['screenshot_capture' => null, 'blur_screenshots' => null, 'screenshot_interval_minutes' => null, 'idle_reminder_minutes' => null, 'usb_monitoring' => null, 'git_remote_monitoring' => null]],
    'monitoring.members.destroy'       => ['delete', fn(array $b, Organization $a) => route('monitoring.members.destroy', ['organization' => $a->slug, 'user' => $b['member']->id])],
    'task-templates.show'              => ['get', fn(array $b, Organization $a) => route('task-templates.show', ['organization' => $a->slug, 'taskTemplate' => $b['taskTemplate']->id])],
    'task-templates.edit'              => ['get', fn(array $b, Organization $a) => route('task-templates.edit', ['organization' => $a->slug, 'taskTemplate' => $b['taskTemplate']->id])],
    'task-templates.update'            => ['put', fn(array $b, Organization $a) => route('task-templates.update', ['organization' => $a->slug, 'taskTemplate' => $b['taskTemplate']->id])],
    'task-templates.destroy'           => ['delete', fn(array $b, Organization $a) => route('task-templates.destroy', ['organization' => $a->slug, 'taskTemplate' => $b['taskTemplate']->id])],
    'time.entries.update'              => ['put', fn(array $b, Organization $a) => route('time.entries.update', ['organization' => $a->slug, 'timeEntry' => $b['timeEntry']->id])],
    'time.entries.destroy'             => ['delete', fn(array $b, Organization $a) => route('time.entries.destroy', ['organization' => $a->slug, 'timeEntry' => $b['timeEntry']->id])],
    'members.show'                     => ['get', fn(array $b, Organization $a) => route('members.show', ['organization' => $a->slug, 'user' => $b['member']->id])],
    'members.role.update'              => ['patch', fn(array $b, Organization $a) => route('members.role.update', ['organization' => $a->slug, 'user' => $b['member']->id])],
    'members.deactivate'               => ['post', fn(array $b, Organization $a) => route('members.deactivate', ['organization' => $a->slug, 'user' => $b['member']->id])],
    'members.reactivate'               => ['post', fn(array $b, Organization $a) => route('members.reactivate', ['organization' => $a->slug, 'user' => $b['member']->id])],
    'invitations.destroy'              => ['delete', fn(array $b, Organization $a) => route('invitations.destroy', ['organization' => $a->slug, 'invitation' => $b['invitation']->id])],
    'invitations.resend'               => ['post', fn(array $b, Organization $a) => route('invitations.resend', ['organization' => $a->slug, 'invitation' => $b['invitation']->id])],
    'alerts.edit'                      => ['get', fn(array $b, Organization $a) => route('alerts.edit', ['organization' => $a->slug, 'alert' => $b['alert']->id])],
    'alerts.update'                    => ['put', fn(array $b, Organization $a) => route('alerts.update', ['organization' => $a->slug, 'alert' => $b['alert']->id])],
    'alerts.pause'                     => ['post', fn(array $b, Organization $a) => route('alerts.pause', ['organization' => $a->slug, 'alert' => $b['alert']->id])],
    'alerts.resume'                    => ['post', fn(array $b, Organization $a) => route('alerts.resume', ['organization' => $a->slug, 'alert' => $b['alert']->id])],
    'alerts.duplicate'                 => ['post', fn(array $b, Organization $a) => route('alerts.duplicate', ['organization' => $a->slug, 'alert' => $b['alert']->id])],
    'alerts.destroy'                   => ['delete', fn(array $b, Organization $a) => route('alerts.destroy', ['organization' => $a->slug, 'alert' => $b['alert']->id])],
    'allowed-domains.destroy'          => ['delete', fn(array $b, Organization $a) => route('allowed-domains.destroy', ['organization' => $a->slug, 'allowedDomain' => $b['allowedDomain']->id])],
    'security.events.update'           => ['patch', fn(array $b, Organization $a) => route('security.events.update', ['organization' => $a->slug, 'event' => $b['securityEvent']->id]), ['status' => 'reviewed']],
]);

test('an owner reaching another organization record through their own organization gets a 404', function (string $method, Closure $url, array $payload = []): void {
    $owner = User::factory()->withOrganization()->create();
    $other = organizationWithRecords();

    actingAs($owner)
        ->{$method}($url($other, $owner->currentOrganization), $payload)
        ->assertNotFound();
})->with('routes bound to another organization record');

test('nothing in the other organization changes after a cross-organization attempt', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $a     = $owner->currentOrganization;
    $other = organizationWithRecords();

    actingAs($owner)->put(route('projects.update', ['organization' => $a->slug, 'project' => $other['project']->id]), ['name' => 'Hijacked']);
    actingAs($owner)->delete(route('roles.destroy', ['organization' => $a->slug, 'role' => $other['role']->id]));
    actingAs($owner)->delete(route('task-templates.destroy', ['organization' => $a->slug, 'taskTemplate' => $other['taskTemplate']->id]));
    actingAs($owner)->delete(route('time.entries.destroy', ['organization' => $a->slug, 'timeEntry' => $other['timeEntry']->id]));

    $other['organization']->run(function () use ($other): void {
        expect($other['project']->fresh()->name)->toBe($other['project']->name)
            ->and(Role::query()->whereKey($other['role']->id)->exists())->toBeTrue()
            ->and(TaskTemplate::query()->whereKey($other['taskTemplate']->id)->exists())->toBeTrue()
            ->and(TimeEntry::query()->whereKey($other['timeEntry']->id)->exists())->toBeTrue();
    });
});

test('a task of another organization cannot be reached through an own project', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $a     = $owner->currentOrganization;
    $other = organizationWithRecords();

    $ownProject = $a->run(fn() => Project::factory()->create());

    actingAs($owner)
        ->put(route('projects.tasks.update', ['organization' => $a->slug, 'project' => $ownProject->id, 'task' => $other['task']->id]), ['title' => 'Hijacked'])
        ->assertNotFound();
});

test('a role of another organization cannot be assigned to a member', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $a      = $owner->currentOrganization;
    $member = activeMemberOf($a);
    $other  = organizationWithRecords();

    actingAs($owner)
        ->patch(route('members.role.update', ['organization' => $a->slug, 'user' => $member->id]), ['role' => $other['role']->slug])
        ->assertSessionHasErrors('role');

    expect(App\Models\OrganizationUser::roleSlugOf($a, $member))->toBe(DefaultOrganizationRoles::MEMBER);
});

test('a usb event of another organization cannot receive files through an own organization', function (): void {
    $a      = Organization::factory()->create();
    $b      = Organization::factory()->create();
    $member = activeMemberOf($a);

    $b->users()->attach($member, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $event = $b->run(fn(): UsbDeviceEvent => UsbDeviceEvent::factory()->by($member)->withFileSnapshot(1)->create());

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        "/api/organizations/{$a->slug}/usb-device-events/{$event->client_event_id}/files",
        ['files' => [['parent_path' => '/', 'name' => 'secret.txt', 'is_directory' => false, 'size_bytes' => 1]]],
    )->assertNotFound();

    expect(UsbVolumeFile::query()->count())->toBe(0);
});

test('a project of another organization cannot receive a task created through an own organization', function (): void {
    $a      = Organization::factory()->create();
    $b      = Organization::factory()->create();
    $member = activeMemberOf($a);

    $b->users()->attach($member, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $b->run(fn(): Project => Project::factory()->create());
    attachToProject($b, $project, $member);

    $this->withHeaders(tokenHeaderFor($member))->postJson(
        route('api.organizations.tasks.store', ['organization' => $a->slug]),
        ['title' => 'Cross organization task', 'project_id' => $project->id],
    )->assertUnprocessable()->assertJsonValidationErrors(['project_id']);

    expect(Task::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(DB::table('task_pins')->count())->toBe(0);
});

test('a usb event of another organization cannot be opened in the files sheet', function (): void {
    $owner  = User::factory()->withOrganization()->create();
    $a      = $owner->currentOrganization;
    $b      = Organization::factory()->create();
    $member = activeMemberOf($a);

    $b->users()->attach($member, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $event = $b->run(fn(): UsbDeviceEvent => UsbDeviceEvent::factory()->by($member)->withFileSnapshot(1)->create());

    actingAs($owner)
        ->get(route('members.show', ['organization' => $a->slug, 'user' => $member->id, 'filesEvent' => $event->id]))
        ->assertNotFound();
});

test('the usb devices tab of a member of another organization is not found', function (): void {
    $owner    = User::factory()->withOrganization()->create();
    $a        = $owner->currentOrganization;
    $outsider = activeMemberOf(Organization::factory()->create());

    actingAs($owner)
        ->get(route('members.show', ['organization' => $a->slug, 'user' => $outsider->id, 'tab' => 'usb-devices']))
        ->assertNotFound();
});

test('a timebox on a task of another organization cannot be reached through an own organization', function (string $method, string $routeName, array $payload): void {
    $a      = Organization::factory()->create();
    $b      = Organization::factory()->create();
    $member = activeMemberOf($a);

    $b->users()->attach($member, ['role_id' => $b->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $b->run(fn(): Project => Project::factory()->create());
    attachToProject($b, $project, $member);

    $task = $b->run(fn(): Task => Task::factory()->create(['project_id' => $project->id]));
    $b->run(fn() => Timebox::factory()->create(['user_id' => $member->id, 'task_id' => $task->id, 'limit_seconds' => 7200]));

    $before = DB::table('timeboxes')->get()->toArray();

    $this->withHeaders(tokenHeaderFor($member))->json(
        $method,
        route($routeName, ['organization' => $a->slug, 'taskId' => $task->id]),
        $payload,
    )->assertNotFound();

    expect(DB::table('timeboxes')->get()->toArray())->toEqual($before);
})->with([
    'create'              => ['POST', 'api.organizations.tasks.timebox.store', ['limit_seconds' => 3600, 'counts' => 'today', 'on_limit' => 'notify', 'warn_before_limit' => true]],
    'edit'                => ['PATCH', 'api.organizations.tasks.timebox.update', ['limit_seconds' => 3600, 'counts' => 'today', 'on_limit' => 'notify', 'warn_before_limit' => true]],
    'remove'              => ['DELETE', 'api.organizations.tasks.timebox.destroy', []],
    'record notification' => ['POST', 'api.organizations.tasks.timebox.notifications.store', ['kind' => 'limit']],
]);

test('the git remotes tab of a member of another organization is not found', function (): void {
    $owner    = User::factory()->withOrganization()->create();
    $a        = $owner->currentOrganization;
    $outsider = activeMemberOf(Organization::factory()->create());

    actingAs($owner)
        ->get(route('members.show', ['organization' => $a->slug, 'user' => $outsider->id, 'tab' => 'git-remotes']))
        ->assertNotFound();
});
