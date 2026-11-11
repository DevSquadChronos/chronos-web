<?php

declare(strict_types = 1);

use App\Enums\TimeDoctorConnectionStatus;
use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Import\QueueTimeDoctorImport;
use App\Services\TimeDoctor\Jobs\ImportTimeDoctorUsers;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    config(['queue.connections.redis-long-timeout' => ['driver' => 'sync']]);

    Notification::fake();
    Mail::fake();
});

function tdRequestsTo(string $path): int
{
    return Http::recorded(fn(Request $request) => parse_url($request->url(), PHP_URL_PATH) === $path)->count();
}

test('an import with an empty company completes and keeps credentials', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    Http::fake([
        'td.test/api/1.0/login'     => Http::response(['data' => ['token' => 'login-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
        'td.test/api/1.0/users*'    => Http::response(['data' => []]),
        'td.test/api/1.0/projects*' => Http::response(['data' => []]),
        'td.test/api/1.0/tasks*'    => Http::response(['data' => []]),
    ]);

    $import = $this->runTimeDoctorImport($organization, $owner);

    expect($import->status)->toBe(TimeDoctorImportStatus::Completed)
        ->and($import->current_phase)->toBeNull()
        ->and($import->completed_steps)->toBe(5)
        ->and($import->started_at)->not->toBeNull()
        ->and($import->finished_at)->not->toBeNull()
        ->and($import->summary['users'])->toEqual(['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0])
        ->and($import->summary['notes'][0])->toContain('Developer role');

    $connection->refresh();

    expect($connection->credentialsAreStored())->toBeTrue()
        ->and($connection->status)->toBe(TimeDoctorConnectionStatus::Connected);
});

test('an import logs in once before its jobs run and the jobs use that token', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    $organization->run(fn() => $connection->update(['token_expires_at' => now()->subMinute()]));
    Http::fake([
        'td.test/api/1.0/login'     => Http::response(['data' => ['token' => 'fresh-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
        'td.test/api/1.0/users*'    => Http::response(['data' => []]),
        'td.test/api/1.0/projects*' => Http::response(['data' => []]),
        'td.test/api/1.0/tasks*'    => Http::response(['data' => []]),
    ]);

    $this->runTimeDoctorImport($organization, $owner);

    expect(tdRequestsTo('/api/1.0/login'))->toBe(1);
    Http::assertSent(fn(Request $request) => str_contains($request->url(), '/users') && str_contains($request->url(), 'token=fresh-token'));
});

test('a login that fails before the import is queued fails the import and queues no job', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    Http::fake(['td.test/api/1.0/login' => Http::response(['message' => 'invalid'], 401)]);
    Bus::fake();

    $import = $organization->run(fn() => TimeDoctorImport::factory()->create([
        'time_doctor_connection_id' => $connection->id,
        'started_by_user_id'        => $owner->id,
        'current_phase'             => TimeDoctorImportPhase::Users,
        'total_steps'               => 5,
    ]));

    $organization->run(fn() => resolve(QueueTimeDoctorImport::class)->handle($import));

    $import = $organization->run(fn() => $import->fresh());

    expect($import->status)->toBe(TimeDoctorImportStatus::Failed)
        ->and($import->last_error)->toBe('The Time Doctor email or password is incorrect.')
        ->and($import->finished_at)->not->toBeNull();
    Bus::assertNothingDispatched();
});

test('a 401 mid phase fails the import and a resume logs in again without double counting', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();

    Http::fake([
        'td.test/api/1.0/login'  => Http::response(['data' => ['token' => 'fresh-token', 'expiresAt' => null]]),
        'td.test/api/1.0/users*' => Http::sequence()
            ->push(['message' => 'expired'], 401)
            ->push(['data' => [
                ['id' => 'u1', 'email' => 'ana@example.com', 'name' => 'Ana', 'active' => true, 'deletedAt' => null],
                ['id' => 'u2', 'email' => 'bia@example.com', 'name' => 'Bia', 'active' => true, 'deletedAt' => null],
            ]]),
        'td.test/api/1.0/projects*'         => Http::response(['data' => []]),
        'td.test/api/1.0/tasks*'            => Http::response(['data' => []]),
        'td.test/api/1.0/activity/worklog*' => Http::response(['data' => [[]]]),
    ]);

    $import = $this->runTimeDoctorImport($organization, $owner, now()->toDateString());

    expect($import->status)->toBe(TimeDoctorImportStatus::Failed)
        ->and($import->last_error)->toBe('The Time Doctor token is invalid or expired. Log in again.')
        ->and($import->current_phase)->toBe(TimeDoctorImportPhase::Users)
        ->and(tdRequestsTo('/api/1.0/login'))->toBe(1);

    $import = $organization->run(function () use ($import): TimeDoctorImport {
        rescue(fn() => resolve(App\Services\TimeDoctor\Actions\Import\ResumeTimeDoctorImport::class)->handle($import), report: false);

        return $import->refresh();
    });

    expect($import->status)->toBe(TimeDoctorImportStatus::Completed)
        ->and($import->summary['users']['created'])->toBe(2)
        ->and(tdRequestsTo('/api/1.0/login'))->toBe(2);
});

test('invalid credentials on re-login fail the import and keep credentials', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    $organization->run(fn() => $connection->update(['token' => null]));

    Http::fake(['td.test/api/1.0/login' => Http::response(['message' => 'invalid'], 401)]);

    $import = $this->runTimeDoctorImport($organization, $owner);

    expect($import->status)->toBe(TimeDoctorImportStatus::Failed)
        ->and($import->last_error)->toBe('The Time Doctor email or password is incorrect.')
        ->and($import->current_phase)->toBe(TimeDoctorImportPhase::Users)
        ->and($connection->refresh()->credentialsAreStored())->toBeTrue();
});

test('a rate limit fails the import with its message so it can be resumed', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();

    Http::fake(['td.test/api/1.0/users*' => Http::response([], 429, ['Retry-After' => '120'])]);

    $import = $organization->run(fn() => TimeDoctorImport::factory()->create([
        'time_doctor_connection_id' => $organization->run(fn() => TimeDoctorConnection::query()->value('id')),
        'started_by_user_id'        => $owner->id,
        'current_phase'             => TimeDoctorImportPhase::Users,
        'total_steps'               => 5,
    ]));

    rescue(fn() => $organization->run(fn() => ImportTimeDoctorUsers::dispatchSync($organization, $import->id)), report: false);

    $import = $organization->run(fn() => $import->fresh());

    expect($import->status)->toBe(TimeDoctorImportStatus::Failed)
        ->and($import->last_error)->toContain('Time Doctor is unavailable (status 429)')
        ->and($import->current_phase)->toBe(TimeDoctorImportPhase::Users);
});

test('a resumed import skips completed phases', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    Http::fake([
        'td.test/api/1.0/login'  => Http::response(['data' => ['token' => 'login-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
        'td.test/api/1.0/tasks*' => Http::response(['data' => []]),
    ]);

    $import = $organization->run(fn() => TimeDoctorImport::factory()->failed('boom')->create([
        'time_doctor_connection_id' => $connection->id,
        'started_by_user_id'        => $owner->id,
        'current_phase'             => TimeDoctorImportPhase::Tasks,
        'completed_steps'           => 2,
        'total_steps'               => 5,
    ]));

    $organization->run(fn() => resolve(App\Services\TimeDoctor\Actions\Import\ResumeTimeDoctorImport::class)->handle($import));

    $import = $organization->run(fn() => $import->fresh());

    expect($import->status)->toBe(TimeDoctorImportStatus::Completed)
        ->and($import->completed_steps)->toBe(5)
        ->and(tdRequestsTo('/api/1.0/users'))->toBe(0)
        ->and(tdRequestsTo('/api/1.0/projects'))->toBe(0)
        ->and(tdRequestsTo('/api/1.0/tasks'))->toBe(1);
});

test('the failed hook marks the import failed and keeps credentials', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    $import                              = $organization->run(fn() => TimeDoctorImport::factory()->running()->create([
        'time_doctor_connection_id' => $connection->id,
        'started_by_user_id'        => $owner->id,
    ]));

    (new ImportTimeDoctorUsers($organization, $import->id))->failed(new RuntimeException('x'));

    $import = $organization->run(fn() => $import->fresh());

    expect($import->status)->toBe(TimeDoctorImportStatus::Failed)
        ->and($import->last_error)->not->toBeNull()
        ->and($connection->refresh()->credentialsAreStored())->toBeTrue();
});

test('a re-run of a partially imported phase keeps the counts of records written by the earlier attempt', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    $ana                                 = User::factory()->create(['email' => 'ana@example.com']);

    $import = $organization->run(function () use ($organization, $ana, $owner, $connection): TimeDoctorImport {
        $organization->users()->attach($ana, [
            'role_id'        => $organization->roleIdFor(App\Support\DefaultOrganizationRoles::MEMBER),
            'time_doctor_id' => 'u1',
        ]);

        return TimeDoctorImport::factory()->failed('rate limited')->create([
            'time_doctor_connection_id' => $connection->id,
            'started_by_user_id'        => $owner->id,
            'start_date'                => '2026-11-01',
            'current_phase'             => TimeDoctorImportPhase::Users,
            'completed_steps'           => 0,
            'summary'                   => ['users' => ['created' => 1, 'updated' => 0, 'skipped' => 1, 'failed' => 0]],
        ]);
    });

    Http::fake([
        'td.test/api/1.0/login'  => Http::response(['data' => ['token' => 'login-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
        'td.test/api/1.0/users*' => Http::response(['data' => [
            ['id' => 'u1', 'email' => 'ana@example.com', 'name' => 'Ana', 'active' => true, 'deletedAt' => null],
            ['id' => 'u2', 'email' => 'bia@example.com', 'name' => 'Bia', 'active' => true, 'deletedAt' => null],
            ['id' => 'u3', 'email' => null, 'name' => 'No Mail', 'active' => true, 'deletedAt' => null],
        ]]),
        'td.test/api/1.0/projects*'         => Http::response(['data' => []]),
        'td.test/api/1.0/tasks*'            => Http::response(['data' => []]),
        'td.test/api/1.0/activity/worklog*' => Http::response(['data' => [[]]]),
    ]);

    $import = $organization->run(function () use ($import): TimeDoctorImport {
        resolve(App\Services\TimeDoctor\Actions\Import\ResumeTimeDoctorImport::class)->handle($import);

        return $import->refresh();
    });

    expect($import->status)->toBe(TimeDoctorImportStatus::Completed)
        ->and($import->summary['users'])->toEqual(['created' => 2, 'updated' => 0, 'skipped' => 1, 'failed' => 0]);
});
