<?php

declare(strict_types = 1);

use App\Actions\Organizations\DeleteOrganization;
use App\Enums\OrganizationPermission;
use App\Models\Activity;
use App\Models\GitRemoteEvent;
use App\Models\MonitoringSetting;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TaskPin;
use App\Models\TaskTemplate;
use App\Models\Timebox;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use App\Models\UsbDeviceEvent;
use App\Models\UsbVolumeFile;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

test('an owner can delete their organization', function (): void {
    $owner          = User::factory()->withOrganization()->create();
    $organization   = $owner->currentOrganization;
    $organizationId = $organization->id;

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => $organization->name,
        ])
        ->assertRedirect(route('onboarding.organization.create'));

    expect(Organization::find($organizationId))->toBeNull()
        ->and(DB::connection(config('tenancy.database.central_connection'))->table('organization_user')->where('organization_id', $organizationId)->exists())->toBeFalse();
});

test('deleting an organization removes its data and screenshot files and leaves another organization intact', function (): void {
    Storage::fake('local');

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $other        = User::factory()->withOrganization()->create()->currentOrganization;

    $seed = function (Organization $organization, User $member): void {
        $organization->run(function () use ($organization, $member): void {
            $project = Project::factory()->create();
            attachToProject($organization, $project, $member);

            $entry   = TimeEntry::factory()->forProject($project)->forUser($member->id)->create();
            $session = TrackingSession::factory()->create(['user_id' => $member->id]);
            $period  = TrackingSessionPeriod::factory()->create(['tracking_session_id' => $session->id, 'time_entry_id' => $entry->id]);
            $path    = "{$organization->slug}/screenshot/{$member->id}/shot.png";

            Storage::disk('local')->put($path, 'png');

            Screenshot::factory()->create([
                'time_entry_id'              => $entry->id,
                'tracking_session_period_id' => $period->id,
                'disk'                       => 'local',
                'path'                       => $path,
            ]);
            Activity::factory()->create(['tracking_session_id' => $session->id]);
            TaskTemplate::factory()->create();
            $task = Task::factory()->create(['project_id' => $project->id]);
            TaskPin::factory()->create(['user_id' => $member->id, 'task_id' => $task->id]);
            Timebox::factory()->create(['user_id' => $member->id, 'task_id' => $task->id]);
            MonitoringSetting::factory()->create();

            $usbEvent = UsbDeviceEvent::factory()->by($member)->withFileSnapshot(1)->create();
            UsbVolumeFile::factory()->for($usbEvent, 'usbDeviceEvent')->create();

            GitRemoteEvent::factory()->by($member)->create();
        });
    };

    $seed($organization, $owner);
    $seed($other, $other->users()->first());

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => $organization->name,
        ])
        ->assertRedirect();

    $organizationTables = [
        'roles', 'organization_user', 'projects', 'project_user', 'tasks', 'task_templates', 'time_entries',
        'tracking_sessions', 'activities', 'screenshots', 'monitoring_settings', 'usb_device_events', 'task_pins',
        'timeboxes', 'git_remote_events',
    ];

    foreach ($organizationTables as $table) {
        expect(DB::table($table)->where('organization_id', $organization->id)->count())->toBe(0, $table)
            ->and(DB::table($table)->where('organization_id', $other->id)->count())->toBeGreaterThan(0, $table);
    }

    $usbVolumeFilesOf = fn(Organization $organization): int => DB::table('usb_volume_files')
        ->whereIn('usb_device_event_id', DB::table('usb_device_events')->where('organization_id', $organization->id)->select('id'))
        ->count();

    expect(DB::table('usb_volume_files')->count())->toBe(1)
        ->and($usbVolumeFilesOf($other))->toBe(1);

    Storage::disk('local')->assertMissing("{$organization->slug}/screenshot/{$owner->id}/shot.png");
    expect(Storage::disk('local')->allFiles($other->slug))->toHaveCount(1);
});

test('an organization without a slug refuses to delete its storage', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('unrelated/file.png', 'png');

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->forceFill(['slug' => ''])->saveQuietly();

    expect(fn() => app(DeleteOrganization::class)->handle($organization, $owner))->toThrow(LogicException::class)
        ->and(Organization::query()->whereKey($organization->id)->exists())->toBeTrue()
        ->and(Storage::disk('local')->exists('unrelated/file.png'))->toBeTrue();
});

test('a deleted organization leaves no row behind in any state', function (): void {
    $owner          = User::factory()->withOrganization()->create();
    $organization   = $owner->currentOrganization;
    $organizationId = $organization->id;

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => $organization->name,
        ]);

    $survivingRows = DB::connection(config('tenancy.database.central_connection'))
        ->table('organizations')
        ->where('id', $organizationId)
        ->count();

    expect($survivingRows)->toBe(0);
});

test('a member of a deleted organization is refused with a not found response', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $slug         = $organization->slug;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $slug]), [
            'name' => $organization->name,
        ]);

    actingAs($member)
        ->get(route('dashboard.index', ['organization' => $slug]))
        ->assertNotFound();
});

test('a workspace admin cannot delete the organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($admin, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

    actingAs($admin)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => $organization->name,
        ])
        ->assertForbidden();

    expect(Organization::find($organization->id))->not->toBeNull();
});

test('deleting with the wrong confirmation name fails validation', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => 'not the right name',
        ])
        ->assertSessionHasErrors('name');

    expect(Organization::find($organization->id))->not->toBeNull();
});

test('a non-owner role granted every remaining permission still cannot delete the organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $role = $organization->run(function () {
        $role = Role::factory()->create(['name' => 'Super Manager', 'slug' => 'super-manager']);

        foreach ([
            OrganizationPermission::ManageOrganization,
            OrganizationPermission::ManageMembers,
            OrganizationPermission::ManageRoles,
            OrganizationPermission::ManageProjects,
        ] as $permission) {
            $role->rolePermissions()->create(['permission' => $permission->value]);
        }

        return $role;
    });

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor($role->slug)]);

    actingAs($member)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => $organization->name,
        ])
        ->assertForbidden();

    expect(Organization::find($organization->id))->not->toBeNull();
});

test('a member who belongs to another organization is reassigned to it after deletion', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $otherOrganization = Organization::factory()->create();
    $otherOrganization->users()->attach($member, ['role_id' => $otherOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => $organization->name,
        ]);

    expect($member->refresh()->current_organization_id)->toBe($otherOrganization->id);
});

test('a member with no other organization is left without a current organization', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organization->slug]), [
            'name' => $organization->name,
        ]);

    expect($member->refresh()->current_organization_id)->toBeNull();

    actingAs($member)
        ->get(route('home'))
        ->assertRedirect(route('onboarding.organization.create'));
});

test('the owner is redirected to another organization they belong to after deleting the current one', function (): void {
    $owner                = User::factory()->withOrganization()->create();
    $organizationToDelete = $owner->currentOrganization;

    $otherOrganization = Organization::factory()->create();
    $otherOrganization->users()->attach($owner, ['role_id' => $otherOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organizationToDelete->slug]), [
            'name' => $organizationToDelete->name,
        ])
        ->assertRedirect($otherOrganization->dashboardUrl());

    expect($owner->refresh()->current_organization_id)->toBe($otherOrganization->id);
});

test('a member whose current organization is not the one being deleted is left untouched', function (): void {
    $owner                = User::factory()->withOrganization()->create();
    $organizationToDelete = $owner->currentOrganization;

    $olderOrganization   = Organization::factory()->create(['created_at' => now()->subDay()]);
    $currentOrganization = Organization::factory()->create();

    $member = User::factory()->create(['current_organization_id' => $currentOrganization->id]);
    $organizationToDelete->users()->attach($member, ['role_id' => $organizationToDelete->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $olderOrganization->users()->attach($member, ['role_id' => $olderOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $currentOrganization->users()->attach($member, ['role_id' => $currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($owner)
        ->delete(route('organization.destroy', ['organization' => $organizationToDelete->slug]), [
            'name' => $organizationToDelete->name,
        ]);

    expect($member->refresh()->current_organization_id)->toBe($currentOrganization->id);
});

test('an organization is still deleted, and the failure logged, when its screenshot disk cannot be reached', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->run(fn() => Screenshot::factory()->create(['disk' => 'missing-disk']));
    Log::spy();

    app(DeleteOrganization::class)->handle($organization, $owner);

    expect(Organization::find($organization->id))->toBeNull();
    Log::shouldHaveReceived('error')->once()->withArgs(fn(string $message, array $context) => $message === 'Could not delete the screenshot files of a deleted organization.'
        && $context['organization_id'] === $organization->id
        && $context['disk'] === 'missing-disk');
});
