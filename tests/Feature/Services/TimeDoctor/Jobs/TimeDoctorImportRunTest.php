<?php

declare(strict_types = 1);

use App\Enums\TimeDoctorConnectionStatus;
use App\Models\TimeDoctorConnection;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
});

function tdRequestsTo(string $path): int
{
    return Http::recorded(fn(Request $request) => parse_url($request->url(), PHP_URL_PATH) === $path)->count();
}

/** @return array<string, mixed> */
function emptyCompanyFakes(string $token = 'login-token'): array
{
    return [
        'td.test/api/1.0/login'     => Http::response(['data' => ['token' => $token, 'expiresAt' => now()->addDay()->toIso8601String()]]),
        'td.test/api/1.0/users*'    => Http::response(['data' => []]),
        'td.test/api/1.0/projects*' => Http::response(['data' => []]),
        'td.test/api/1.0/tasks*'    => Http::response(['data' => []]),
    ];
}

test('an import with an empty company finishes with a summary and keeps credentials', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();
    Http::fake(emptyCompanyFakes());

    $connection = $this->runTimeDoctorImport($organization, $owner);
    $batch      = $connection->importBatch();

    expect($batch->name)->toBe('Time Doctor import')
        ->and($batch->finished())->toBeTrue()
        ->and($batch->failedJobs)->toBe(0)
        ->and($connection->importIsRunning())->toBeFalse()
        ->and($connection->import_summary['counts']['user'])->toEqual(['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0])
        ->and($connection->import_summary['notes'][0])->toContain('Developer role')
        ->and($connection->import_summary['finishedAt'])->not->toBeNull()
        ->and($connection->credentialsAreStored())->toBeTrue()
        ->and($connection->status)->toBe(TimeDoctorConnectionStatus::Connected);
});

test('an import logs in once before its jobs run and the jobs use that token', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    $organization->run(fn() => $connection->update(['token_expires_at' => now()->subMinute()]));
    Http::fake(emptyCompanyFakes('fresh-token'));

    $this->runTimeDoctorImport($organization, $owner);

    expect(tdRequestsTo('/api/1.0/login'))->toBe(1);
    Http::assertSent(fn(Request $request) => str_contains($request->url(), '/users') && str_contains($request->url(), 'token=fresh-token'));
});

test('a login that fails at start queues nothing and stores no batch', function (): void {
    [$organization, $owner, $connection] = $this->connectedTimeDoctorOrganization();
    Http::fake(['td.test/api/1.0/login' => Http::response(['message' => 'invalid'], 401)]);
    Bus::fake();

    expect(fn() => $organization->run(fn() => resolve(App\Services\TimeDoctor\Actions\Import\StartTimeDoctorImport::class)->handle($owner, null)))
        ->toThrow(App\Services\TimeDoctor\Exceptions\TimeDoctorException::class, 'The Time Doctor email or password is incorrect.');

    Bus::assertNothingBatched();
    expect($organization->run(fn() => $connection->fresh()->import_batch_id))->toBeNull();
});

test('a rate limit is retried with a backoff and then listed as failed while the batch still finishes', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();
    Http::fake([
        'td.test/api/1.0/login'  => Http::response(['data' => ['token' => 'login-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
        'td.test/api/1.0/users*' => Http::response([], 429, ['Retry-After' => '120']),
    ]);

    $connection = $this->runTimeDoctorImport($organization, $owner);

    expect($connection->importIsRunning())->toBeFalse()
        ->and($connection->importBatch()->failedJobs)->toBe(1)
        ->and(tdRequestsTo('/api/1.0/users'))->toBe(3)
        ->and($connection->import_summary['failed']['items'][0]['reason'])->toContain('Time Doctor is unavailable (status 429)')
        ->and($connection->import_summary['failed']['items'][0]['entity'])->toBe('user')
        ->and($connection->import_summary['failedJobs'])->toBe(1)
        ->and($connection->credentialsAreStored())->toBeTrue();
});

test('a retry logs in again before calling Time Doctor', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();
    Http::fake([
        'td.test/api/1.0/login'  => Http::response(['data' => ['token' => 'login-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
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

    $connection = $this->runTimeDoctorImport($organization, $owner, now()->toDateString());

    expect($connection->import_summary['counts']['user']['created'])->toBe(2)
        ->and($connection->importBatch()->failedJobs)->toBe(0)
        ->and(tdRequestsTo('/api/1.0/login'))->toBe(2);
});

test('invalid credentials on a retry list the failure and keep credentials', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();
    Http::fake([
        'td.test/api/1.0/login' => Http::sequence()
            ->push(['data' => ['token' => 'login-token', 'expiresAt' => now()->addDay()->toIso8601String()]])
            ->whenEmpty(Http::response(['message' => 'invalid'], 401)),
        'td.test/api/1.0/users*' => Http::response(['message' => 'expired'], 401),
    ]);

    $connection = $this->runTimeDoctorImport($organization, $owner);

    expect($connection->import_summary['failed']['items'][0]['reason'])->toBe('The Time Doctor email or password is incorrect.')
        ->and($connection->credentialsAreStored())->toBeTrue();
});

test('a failing step is listed and the batch is not left running', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();
    Http::fake([
        'td.test/api/1.0/login'     => Http::response(['data' => ['token' => 'login-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
        'td.test/api/1.0/users*'    => Http::response(['data' => []]),
        'td.test/api/1.0/projects*' => Http::response(['data' => 'not-a-list'], 200),
        'td.test/api/1.0/tasks*'    => Http::response(['data' => []]),
    ]);

    $connection = $this->runTimeDoctorImport($organization, $owner);

    expect($connection->importIsRunning())->toBeFalse()
        ->and($connection->import_summary['failed']['total'])->toBe(1);
});

test('a second import cannot start while the first runs but can start after it finished', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();
    Http::fake(emptyCompanyFakes());

    $first  = $this->runTimeDoctorImport($organization, $owner);
    $second = $this->runTimeDoctorImport($organization, $owner);

    expect($second->import_batch_id)->not->toBe($first->import_batch_id)
        ->and($second->importBatch()->finished())->toBeTrue()
        ->and(TimeDoctorConnection::query()->count())->toBe(1);
});
