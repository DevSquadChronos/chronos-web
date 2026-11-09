<?php

declare(strict_types = 1);

use App\Enums\TimeDoctorConnectionStatus;
use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Jobs\RunTimeDoctorImportJob;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(fn() => setUpTimeDoctorImport());

function tdRequestsTo(string $path): int
{
    return Http::recorded(fn(Request $request) => parse_url($request->url(), PHP_URL_PATH) === $path)->count();
}

test('an import with an empty company completes and clears credentials', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany([]);

    $import = runTimeDoctorImport($organization, $owner);

    expect($import->status)->toBe(TimeDoctorImportStatus::Completed)
        ->and($import->current_phase)->toBeNull()
        ->and($import->completed_steps)->toBe(5)
        ->and($import->started_at)->not->toBeNull()
        ->and($import->finished_at)->not->toBeNull()
        ->and($import->summary['users'])->toEqual(['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0])
        ->and($import->summary['notes'][0])->toContain('Developer role');

    $connection->refresh();

    expect($connection->email)->toBeNull()
        ->and($connection->password)->toBeNull()
        ->and($connection->token)->toBeNull()
        ->and($connection->status)->toBe(TimeDoctorConnectionStatus::CredentialsCleared);
});

test('an expired stored token logs in again once', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();
    $organization->run(fn() => $connection->update(['token_expires_at' => now()->subMinute()]));
    fakeTimeDoctorCompany([]);

    runTimeDoctorImport($organization, $owner);

    expect(tdRequestsTo('/api/1.0/login'))->toBe(1);
    Http::assertSent(fn(Request $request) => str_contains($request->url(), 'token=fresh-token'));
});

test('a 401 mid phase logs in again and re-runs the phase without double counting', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();

    Http::fake([
        'td.test/api/1.0/login'  => Http::response(['data' => ['token' => 'fresh-token', 'expiresAt' => null]]),
        'td.test/api/1.0/users*' => Http::sequence()
            ->push(['message' => 'expired'], 401)
            ->push(['data' => [tdUserRow('u1', 'ana@example.com', 'Ana'), tdUserRow('u2', 'bia@example.com', 'Bia')]]),
        'td.test/api/1.0/projects*'         => Http::response(['data' => []]),
        'td.test/api/1.0/tasks*'            => Http::response(['data' => []]),
        'td.test/api/1.0/activity/worklog*' => Http::response(['data' => [[]]]),
    ]);

    $import = runTimeDoctorImport($organization, $owner, now()->toDateString());

    expect($import->status)->toBe(TimeDoctorImportStatus::Completed)
        ->and($import->summary['users']['created'])->toBe(2)
        ->and(tdRequestsTo('/api/1.0/login'))->toBe(1);
});

test('invalid credentials on re-login fail the import and clear credentials', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();
    $organization->run(fn() => $connection->update(['token' => null]));

    Http::fake(['td.test/api/1.0/login' => Http::response(['message' => 'invalid'], 401)]);

    $import = runTimeDoctorImport($organization, $owner);

    expect($import->status)->toBe(TimeDoctorImportStatus::Failed)
        ->and($import->last_error)->toBe('The Time Doctor email or password is incorrect.')
        ->and($import->current_phase)->toBe(TimeDoctorImportPhase::Users)
        ->and($connection->refresh()->credentialsAreStored())->toBeFalse();
});

test('a long rate limit releases the job with the retry delay', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();

    Http::fake(['td.test/api/1.0/users*' => Http::response([], 429, ['Retry-After' => '120'])]);

    $import = $organization->run(fn() => TimeDoctorImport::factory()->create([
        'time_doctor_connection_id' => $organization->run(fn() => App\Models\TimeDoctorConnection::query()->value('id')),
        'started_by_user_id'        => $owner->id,
        'current_phase'             => TimeDoctorImportPhase::Users,
        'total_steps'               => 5,
    ]));

    $job = (new RunTimeDoctorImportJob($organization, $import->id))->withFakeQueueInteractions();

    $organization->run(fn() => resolve(Illuminate\Contracts\Bus\Dispatcher::class)->dispatchNow($job));

    $job->assertReleased(delay: 120);

    expect($organization->run(fn() => $import->fresh()->status))->toBe(TimeDoctorImportStatus::Running);
});

test('a resumed import skips completed phases', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(['tasks' => []]);

    $import = $organization->run(fn() => TimeDoctorImport::factory()->failed('boom')->create([
        'time_doctor_connection_id' => $connection->id,
        'started_by_user_id'        => $owner->id,
        'current_phase'             => TimeDoctorImportPhase::Tasks,
        'completed_steps'           => 2,
        'total_steps'               => 5,
    ]));

    $organization->run(fn() => resolve(App\Services\TimeDoctor\Actions\ResumeTimeDoctorImport::class)->handle($import));

    $import = $organization->run(fn() => $import->fresh());

    expect($import->status)->toBe(TimeDoctorImportStatus::Completed)
        ->and($import->completed_steps)->toBe(5)
        ->and(tdRequestsTo('/api/1.0/users'))->toBe(0)
        ->and(tdRequestsTo('/api/1.0/projects'))->toBe(0)
        ->and(tdRequestsTo('/api/1.0/tasks'))->toBe(1);
});

test('the failed hook marks the import failed and clears credentials', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();
    $import                              = $organization->run(fn() => TimeDoctorImport::factory()->running()->create([
        'time_doctor_connection_id' => $connection->id,
        'started_by_user_id'        => $owner->id,
    ]));

    (new RunTimeDoctorImportJob($organization, $import->id))->failed(new RuntimeException('x'));

    $import = $organization->run(fn() => $import->fresh());

    expect($import->status)->toBe(TimeDoctorImportStatus::Failed)
        ->and($import->last_error)->not->toBeNull()
        ->and($connection->refresh()->credentialsAreStored())->toBeFalse();
});

test('a re-run of a partially imported phase keeps the counts of records written by the earlier attempt', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();
    $ana                                 = App\Models\User::factory()->create(['email' => 'ana@example.com']);

    $import = $organization->run(function () use ($organization, $ana, $owner, $connection): TimeDoctorImport {
        $organization->users()->attach($ana, [
            'role_id'        => $organization->roleIdFor(App\Support\DefaultOrganizationRoles::MEMBER),
            'time_doctor_id' => 'u1',
        ]);

        return TimeDoctorImport::factory()->failed('rate limited')->create([
            'time_doctor_connection_id' => $connection->id,
            'started_by_user_id'        => $owner->id,
            'current_phase'             => TimeDoctorImportPhase::Users,
            'completed_steps'           => 0,
            'summary'                   => ['users' => ['created' => 1, 'updated' => 0, 'skipped' => 1, 'failed' => 0]],
        ]);
    });

    fakeTimeDoctorCompany(['users' => [
        tdUserRow('u1', 'ana@example.com', 'Ana'),
        tdUserRow('u2', 'bia@example.com', 'Bia'),
        tdUserRow('u3', null, 'No Mail'),
    ]]);

    $import = $organization->run(function () use ($import): TimeDoctorImport {
        resolve(App\Services\TimeDoctor\Actions\ResumeTimeDoctorImport::class)->handle($import);

        return $import->refresh();
    });

    expect($import->status)->toBe(TimeDoctorImportStatus::CompletedWithFailures)
        ->and($import->summary['users'])->toEqual(['created' => 2, 'updated' => 0, 'skipped' => 1, 'failed' => 0]);
});
