<?php

declare(strict_types = 1);

use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Models\User;
use App\Services\TimeDoctor\Jobs\ImportTimeDoctorTasks;
use App\Services\TimeDoctor\Jobs\ImportTimeDoctorUsers;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    config(['queue.connections.redis-long-timeout' => ['driver' => 'sync']]);

    Notification::fake();
    Mail::fake();
    Queue::fake();
    Http::fake([
        'td.test/api/1.0/login' => Http::response(['data' => ['token' => 'login-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
    ]);
});

function importStoreRoute(object $organization): string
{
    return route('integrations.time-doctor.imports.store', ['organization' => $organization->slug]);
}

function importResumeRoute(object $organization, TimeDoctorImport $import): string
{
    return route('integrations.time-doctor.imports.resume', ['organization' => $organization->slug, 'timeDoctorImport' => $import->id]);
}

test('an owner starts an import', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();

    actingAs($owner)
        ->post(importStoreRoute($organization), ['start_date' => '2026-01-15'])
        ->assertRedirect(route('integrations.time-doctor.show', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Time Doctor import started']);

    $import = $organization->run(fn() => TimeDoctorImport::query()->sole());

    expect($import->status)->toBe(TimeDoctorImportStatus::Pending)
        ->and($import->started_by_user_id)->toBe($owner->id)
        ->and($import->start_date?->toDateString())->toBe('2026-01-15')
        ->and($import->current_phase)->toBe(TimeDoctorImportPhase::Users)
        ->and($import->total_steps)->toBe(5)
        ->and($import->completed_steps)->toBe(0)
        ->and($import->time_doctor_connection_id)->toBe($connection->id);

    Queue::assertPushed(ImportTimeDoctorUsers::class, 1);
});

test('start date is optional and means full history', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();

    actingAs($owner)->post(importStoreRoute($organization))->assertRedirect();

    expect($organization->run(fn() => TimeDoctorImport::query()->sole())->start_date)->toBeNull();
});

test('members without owner or admin role are forbidden', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    $import                              = $organization->run(fn() => TimeDoctorImport::factory()->failed("boom")->create(['time_doctor_connection_id' => $connection->id, 'started_by_user_id' => $owner->id]));

    foreach ([DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER] as $role) {
        $member = activeMemberOf($organization, $role);

        actingAs($member)->post(importStoreRoute($organization))->assertForbidden();
        actingAs($member)->post(importResumeRoute($organization, $import))->assertForbidden();
    }

    Queue::assertNotPushed(ImportTimeDoctorUsers::class);
});

test('a second import is rejected while one is pending or running', function (TimeDoctorImportStatus $status): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    $organization->run(fn() => TimeDoctorImport::factory()->create([
        'time_doctor_connection_id' => $connection->id,
        'started_by_user_id'        => $owner->id,
        'status'                    => $status,
    ]));

    actingAs($owner)->post(importStoreRoute($organization))->assertSessionHasErrors('import');

    expect($organization->run(fn() => TimeDoctorImport::query()->count()))->toBe(1);
    Queue::assertNotPushed(ImportTimeDoctorUsers::class);
})->with([TimeDoctorImportStatus::Pending, TimeDoctorImportStatus::Running]);

test('an import is rejected without a connection or credentials', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)->post(importStoreRoute($owner->currentOrganization))->assertSessionHasErrors('import');

    $owner->currentOrganization->run(fn() => TimeDoctorConnection::factory()->withoutCredentials()->create());

    actingAs($owner)->post(importStoreRoute($owner->currentOrganization))->assertSessionHasErrors('import');

    Queue::assertNotPushed(ImportTimeDoctorUsers::class);
});

test('start date must be a past or present date', function (string $value): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();

    actingAs($owner)->post(importStoreRoute($organization), ['start_date' => $value])->assertSessionHasErrors('start_date');

    Queue::assertNotPushed(ImportTimeDoctorUsers::class);
})->with(['not a date' => 'nope', 'future' => '2999-01-01']);

test('a failed import resumes at its phase', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    $import                              = $organization->run(fn() => TimeDoctorImport::factory()->failed('boom')->create([
        'time_doctor_connection_id' => $connection->id,
        'started_by_user_id'        => $owner->id,
        'current_phase'             => TimeDoctorImportPhase::Tasks,
        'completed_steps'           => 2,
    ]));

    actingAs($owner)
        ->post(importResumeRoute($organization, $import))
        ->assertRedirect(route('integrations.time-doctor.show', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Time Doctor import resumed']);

    $import = $organization->run(fn() => $import->fresh());

    expect($import->status)->toBe(TimeDoctorImportStatus::Pending)
        ->and($import->last_error)->toBeNull()
        ->and($import->finished_at)->toBeNull()
        ->and($import->current_phase)->toBe(TimeDoctorImportPhase::Tasks)
        ->and($import->completed_steps)->toBe(2);

    Queue::assertPushed(ImportTimeDoctorTasks::class, 1);
    Queue::assertNotPushed(ImportTimeDoctorUsers::class);
});

test('only a failed import can be resumed', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    $import                              = $organization->run(fn() => TimeDoctorImport::factory()->completed()->create([
        'time_doctor_connection_id' => $connection->id,
        'started_by_user_id'        => $owner->id,
    ]));

    actingAs($owner)->post(importResumeRoute($organization, $import))->assertSessionHasErrors('import');

    Queue::assertNotPushed(ImportTimeDoctorUsers::class);
});

test('resume is rejected when credentials are gone', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $import       = $organization->run(function () use ($owner) {
        $connection = TimeDoctorConnection::factory()->withoutCredentials()->create();

        return TimeDoctorImport::factory()->failed('boom')->create(['time_doctor_connection_id' => $connection->id, 'started_by_user_id' => $owner->id]);
    });

    actingAs($owner)->post(importResumeRoute($organization, $import))->assertSessionHasErrors('import');

    Queue::assertNotPushed(ImportTimeDoctorUsers::class);
});

test('resuming another organizations import is a 404', function (): void {
    [$organizationA, $ownerA]               = $this->connectedTimeDoctorOrganization();
    [$organizationB, $ownerB, $connectionB] = $this->connectedTimeDoctorOrganization('co2');
    $importB                                = $organizationB->run(fn() => TimeDoctorImport::factory()->failed('boom')->create([
        'time_doctor_connection_id' => $connectionB->id,
        'started_by_user_id'        => $ownerB->id,
    ]));

    actingAs($ownerA)->post(importResumeRoute($organizationA, $importB))->assertNotFound();

    expect(DB::table('time_doctor_imports')->where('id', $importB->id)->value('status'))->toBe('failed');
});
