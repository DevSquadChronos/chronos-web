<?php

declare(strict_types = 1);

use App\Models\GitRemoteEvent;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\SuspiciousActivityEvent;
use App\Models\SuspiciousActivityOccurrence;
use App\Models\Task;
use App\Models\TaskPin;
use App\Models\TaskTemplate;
use App\Models\Timebox;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\UsbDeviceEvent;
use App\Models\User;

use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

use Stancl\Tenancy\Database\TenantScope;

test('records created through the app are stamped with the current organization', function (): void {
    $owner = User::factory()->withOrganization()->create();
    $a     = $owner->currentOrganization;

    User::factory()->withOrganization()->create();

    actingAs($owner)->post(route('projects.store', ['organization' => $a->slug]), ['name' => 'Stamped project']);
    actingAs($owner)->post(route('roles.store', ['organization' => $a->slug]), ['name' => 'Stamped role']);
    actingAs($owner)->post(route('task-templates.store', ['organization' => $a->slug]), ['name' => 'Stamped template', 'tasks' => [['title' => 'First']]]);

    $project = editTimeProjectFor($a, $owner);
    actingAs($owner)->post(timeEntryStoreUrl($a), timeEntryStorePayload($project))->assertSessionHasNoErrors();

    expect(Project::query()->withoutGlobalScope(TenantScope::class)->where('name', 'Stamped project')->value('organization_id'))->toBe($a->id)
        ->and(Role::query()->withoutGlobalScope(TenantScope::class)->where('name', 'Stamped role')->value('organization_id'))->toBe($a->id)
        ->and(TaskTemplate::query()->withoutGlobalScope(TenantScope::class)->where('name', 'Stamped template')->value('organization_id'))->toBe($a->id)
        ->and(TimeEntry::query()->withoutGlobalScope(TenantScope::class)->sole()->organization_id)->toBe($a->id)
        ->and(TimeEntryAdjustment::query()->withoutGlobalScope(TenantScope::class)->sole()->organization_id)->toBe($a->id);
});

test('names unique within an organization can repeat in another one', function (string $route, array $payload): void {
    $owner      = User::factory()->withOrganization()->create();
    $otherOwner = User::factory()->withOrganization()->create();

    $a = $owner->currentOrganization;
    $b = $otherOwner->currentOrganization;

    actingAs($otherOwner)->post(route($route, ['organization' => $b->slug]), $payload)->assertSessionHasNoErrors();

    actingAs($owner)->post(route($route, ['organization' => $a->slug]), $payload)->assertSessionHasNoErrors();

    actingAs($owner)->post(route($route, ['organization' => $a->slug]), $payload)->assertSessionHasErrors('name');
})->with([
    'project'       => ['projects.store', ['name' => 'Shared name']],
    'role'          => ['roles.store', ['name' => 'Shared name']],
    'task template' => ['task-templates.store', ['name' => 'Shared name', 'tasks' => [['title' => 'First']]]],
]);

test('usb device events reported by the desktop app are stamped with the route organization', function (): void {
    $a      = Organization::factory()->create();
    $b      = Organization::factory()->create();
    $member = activeMemberOf($a);

    $this->withHeaders(tokenHeaderFor($member))->postJson("/api/organizations/{$a->slug}/usb-device-events", [
        'client_event_id'   => Str::uuid()->toString(),
        'action'            => 'connected',
        'device_identifier' => 'disk4s1',
        'occurred_at'       => now()->toIso8601String(),
        'organization_id'   => $b->id,
    ])->assertCreated();

    expect(UsbDeviceEvent::query()->withoutGlobalScope(TenantScope::class)->sole()->organization_id)->toBe($a->id);
});

test('git remote events reported by the desktop app are stamped with the route organization', function (): void {
    $a      = Organization::factory()->create();
    $b      = Organization::factory()->create();
    $member = activeMemberOf($a);

    $this->withHeaders(tokenHeaderFor($member))->postJson("/api/organizations/{$a->slug}/git-remote-events", [
        'client_event_id' => Str::uuid()->toString(),
        'action'          => 'added',
        'repository_path' => '/Users/ana/Projects/chronos',
        'remote_name'     => 'origin',
        'url'             => 'https://github.com/org/chronos.git',
        'occurred_at'     => now()->toIso8601String(),
        'organization_id' => $b->id,
    ])->assertAccepted();

    expect(GitRemoteEvent::query()->withoutGlobalScope(TenantScope::class)->sole()->organization_id)->toBe($a->id);
});

test('suspicious activity reported by the desktop app is stamped with the route organization', function (): void {
    $a      = Organization::factory()->create();
    $b      = Organization::factory()->create();
    $member = activeMemberOf($a);

    $this->withHeaders(tokenHeaderFor($member))->postJson("/api/organizations/{$a->slug}/suspicious-activity-events", [
        'client_event_id' => Str::uuid()->toString(),
        'pattern'         => 'artificial_activity',
        'occurred_at'     => now()->toIso8601String(),
        'organization_id' => $b->id,
    ])->assertAccepted();

    expect(SuspiciousActivityEvent::query()->withoutGlobalScope(TenantScope::class)->sole()->organization_id)->toBe($a->id)
        ->and(SuspiciousActivityOccurrence::query()->withoutGlobalScope(TenantScope::class)->sole()->organization_id)->toBe($a->id);
});

test('tasks created from the desktop app are stamped with the route organization, along with their pin', function (): void {
    $a      = Organization::factory()->create();
    $b      = Organization::factory()->create();
    $member = activeMemberOf($a);

    $project = $a->run(fn(): Project => Project::factory()->create());
    attachToProject($a, $project, $member);

    $this->withHeaders(tokenHeaderFor($member))->postJson("/api/organizations/{$a->slug}/tasks", [
        'title'           => 'Stamped task',
        'project_id'      => $project->id,
        'organization_id' => $b->id,
    ])->assertCreated();

    expect(Task::query()->withoutGlobalScope(TenantScope::class)->sole()->organization_id)->toBe($a->id)
        ->and(TaskPin::query()->withoutGlobalScope(TenantScope::class)->sole()->organization_id)->toBe($a->id);
});

test('timeboxes set from the desktop app are stamped with the route organization', function (): void {
    $a      = Organization::factory()->create();
    $b      = Organization::factory()->create();
    $member = activeMemberOf($a);

    $project = $a->run(fn(): Project => Project::factory()->create());
    attachToProject($a, $project, $member);
    $task = $a->run(fn(): Task => Task::factory()->create(['project_id' => $project->id]));

    $this->withHeaders(tokenHeaderFor($member))->postJson("/api/organizations/{$a->slug}/tasks/{$task->id}/timebox", [
        'limit_seconds'     => 10800,
        'counts'            => 'today',
        'on_limit'          => 'notify',
        'warn_before_limit' => true,
        'organization_id'   => $b->id,
    ])->assertCreated();

    expect(Timebox::query()->withoutGlobalScope(TenantScope::class)->sole()->organization_id)->toBe($a->id);
});
