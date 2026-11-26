<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\Task;
use App\Models\TimeDoctorConnection;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Import\StartTimeDoctorImport;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;

function disconnectRoute(object $organization): string
{
    return route('integrations.time-doctor.destroy', ['organization' => $organization->slug]);
}

test('an owner disconnects and imported data stays', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    [$project, $task, $entry] = $organization->run(function () {
        TimeDoctorConnection::factory()->create(['import_batch_id' => fake()->uuid(), 'import_summary' => ['counts' => []]]);

        return [
            Project::factory()->create(['time_doctor_id' => 'p1']),
            Task::factory()->create(['time_doctor_id' => 't1']),
            TimeEntry::factory()->create(['time_doctor_key' => 'k1']),
        ];
    });

    $organization->users()->updateExistingPivot($owner->id, ['time_doctor_id' => 'u1']);

    actingAs($owner)
        ->delete(disconnectRoute($organization))
        ->assertRedirect(route('integrations.index', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Time Doctor disconnected']);

    expect(DB::table('time_doctor_connections')->count())->toBe(0)
        ->and(DB::table('projects')->where('id', $project->id)->exists())->toBeTrue()
        ->and(DB::table('tasks')->where('id', $task->id)->exists())->toBeTrue()
        ->and(DB::table('time_entries')->where('id', $entry->id)->exists())->toBeTrue()
        ->and(DB::table('organization_user')->where('user_id', $owner->id)->value('time_doctor_id'))->toBe('u1');
});

test('disconnecting drops a pending company pick', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->run(fn() => TimeDoctorConnection::factory()->create());

    actingAs($owner)->withSession(['time_doctor_pending_connect' => 'x'])->delete(disconnectRoute($organization));

    expect(session()->has('time_doctor_pending_connect'))->toBeFalse();
});

test('disconnecting when not connected is a 404', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)->delete(disconnectRoute($owner->currentOrganization))->assertNotFound();
});

test('members without owner or admin role are forbidden', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $organization->run(fn() => TimeDoctorConnection::factory()->create());

    foreach ([DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER] as $role) {
        actingAs(activeMemberOf($organization, $role))->delete(disconnectRoute($organization))->assertForbidden();
    }

    expect(DB::table('time_doctor_connections')->count())->toBe(1);
});

test('another organization cannot disconnect this connection', function (): void {
    $ownerA = User::factory()->withOrganization()->create();
    $ownerB = User::factory()->withOrganization()->create();

    $ownerA->currentOrganization->run(fn() => TimeDoctorConnection::factory()->create());

    actingAs($ownerB)->delete(disconnectRoute($ownerB->currentOrganization))->assertNotFound();

    expect(DB::table('time_doctor_connections')->where('organization_id', $ownerA->currentOrganization->id)->count())->toBe(1);
});

test('disconnecting during a running import cancels the batch and its jobs end quietly', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    config(['queue.default' => 'database']);
    Http::fake();

    $batchId = $organization->run(function () use ($organization, $connection): string {
        $batch = resolve(StartTimeDoctorImport::class)->queueBatch($organization);
        $connection->update(['import_batch_id' => $batch->id]);

        return $batch->id;
    });

    expect(Bus::findBatch($batchId)->cancelled())->toBeFalse();

    actingAs($owner)->delete(disconnectRoute($organization))->assertRedirect();

    $this->drainTimeDoctorQueue();

    expect(Bus::findBatch($batchId)->cancelled())->toBeTrue()
        ->and(DB::table('time_doctor_connections')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);

    Http::assertNothingSent();
});
