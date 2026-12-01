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

test('a second import cannot start while the first runs but can start after it finished', function (): void {
    [$organization, $owner] = $this->connectedTimeDoctorOrganization();
    Http::fake(emptyCompanyFakes());

    $first  = $this->runTimeDoctorImport($organization, $owner);
    $second = $this->runTimeDoctorImport($organization, $owner);

    expect($second->import_batch_id)->not->toBe($first->import_batch_id)
        ->and($second->importBatch()->finished())->toBeTrue()
        ->and(TimeDoctorConnection::query()->count())->toBe(1);
});
