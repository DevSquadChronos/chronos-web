<?php

declare(strict_types = 1);

use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    config(['queue.default' => 'database']);
    Http::fake([
        'td.test/api/1.0/login' => Http::response(['data' => ['token' => 'login-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
    ]);
});

function importStoreRoute(object $organization): string
{
    return route('integrations.time-doctor.imports.store', ['organization' => $organization->slug]);
}

function queuedImportJobs(): int
{
    return DB::table('jobs')->count();
}

test('an owner starts an import as one batch', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();

    actingAs($owner)
        ->post(importStoreRoute($organization), ['start_date' => '2026-01-15'])
        ->assertRedirect(route('integrations.time-doctor.show', ['organization' => $organization->slug]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Time Doctor import started']);

    $connection = $organization->run(fn() => $connection->fresh());
    $batch      = $connection->importBatch();

    expect($batch->name)->toBe('Time Doctor import')
        ->and($batch->totalJobs)->toBe(1)
        ->and($batch->allowsFailures())->toBeTrue()
        ->and($connection->importIsRunning())->toBeTrue()
        ->and($connection->import_started_by_user_id)->toBe($owner->id)
        ->and($connection->import_start_date?->toDateString())->toBe('2026-01-15')
        ->and($connection->import_summary)->toBeNull()
        ->and($connection->token)->toBe('login-token')
        ->and(queuedImportJobs())->toBe(1);

    $queuedJob = unserialize(json_decode((string) DB::table('jobs')->value('payload'), true)['data']['command']);

    expect($queuedJob->afterCommit)->toBeTrue();
});

test('start date is optional and means the last year', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();

    actingAs($owner)->post(importStoreRoute($organization))->assertRedirect();

    expect($organization->run(fn() => $connection->fresh())->import_start_date)->toBeNull();
});

test('members without owner or admin role are forbidden', function (): void {
    [$organization] = $this->connectedTimeDoctorOrganization();

    foreach ([DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER] as $role) {
        actingAs(activeMemberOf($organization, $role))->post(importStoreRoute($organization))->assertForbidden();
    }

    expect(queuedImportJobs())->toBe(0);
});

test('a second import is rejected while one is running', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();

    actingAs($owner)->post(importStoreRoute($organization))->assertSessionHasNoErrors();
    $batchId = $organization->run(fn() => $connection->fresh())->import_batch_id;

    actingAs($owner)->post(importStoreRoute($organization))->assertSessionHasErrors('import');

    expect($organization->run(fn() => $connection->fresh())->import_batch_id)->toBe($batchId)
        ->and(queuedImportJobs())->toBe(1);
});

test('an import is rejected without a connection or credentials', function (): void {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)->post(importStoreRoute($owner->currentOrganization))->assertSessionHasErrors('import');

    $owner->currentOrganization->run(fn() => TimeDoctorConnection::factory()->withoutCredentials()->create());

    actingAs($owner)->post(importStoreRoute($owner->currentOrganization))->assertSessionHasErrors('import');

    expect(queuedImportJobs())->toBe(0);
});

test('start date must be a valid date within the last year', function (string $value): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();

    actingAs($owner)->post(importStoreRoute($organization), ['start_date' => $value])->assertSessionHasErrors('start_date');

    expect(queuedImportJobs())->toBe(0);
})->with(['not a date' => 'nope', 'future' => '2999-01-01', 'older than a year' => '2000-01-01']);

test('a login that fails at start shows the error and queues nothing', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    Http::swap(new Illuminate\Http\Client\Factory());
    Http::fake(['td.test/api/1.0/login' => Http::response(['message' => 'invalid'], 401)]);

    actingAs($owner)
        ->post(importStoreRoute($organization))
        ->assertSessionHasErrors(['import' => 'The Time Doctor email or password is incorrect.']);

    expect($organization->run(fn() => $connection->fresh())->import_batch_id)->toBeNull()
        ->and(queuedImportJobs())->toBe(0);
});
