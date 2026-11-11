<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Import\TimeDoctorImportReport;
use App\Services\TimeDoctor\Jobs\ImportTimeDoctorEntities;
use App\Services\TimeDoctor\Jobs\ImportTimeDoctorWorklogWindow;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    Mail::fake();
    $this->travelTo('2026-11-10 12:00:00');
});

/** @return array<string, string> */
function tdQuery(Request $request): array
{
    parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

    return $query;
}

/** @return list<Request> */
function tdWorklogRequests(): array
{
    return Http::recorded(fn(Request $request) => parse_url($request->url(), PHP_URL_PATH) === '/api/1.0/activity/worklog')
        ->map(fn(array $pair) => $pair[0])
        ->values()
        ->all();
}

/**
 * Links a member to each given Time Doctor user id, as the entities job would have.
 *
 * @param list<string> $userIds
 */
function linkTimeDoctorUsers(Organization $organization, array $userIds): void
{
    foreach ($userIds as $id) {
        $user = User::factory()->create(['email' => "{$id}@example.com"]);

        $organization->run(fn() => $organization->users()->attach($user, [
            'role_id'        => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER),
            'time_doctor_id' => $id,
        ]));
    }
}

/** Fakes only the worklog endpoint; the closure receives the request's query and returns the response. */
function fakeWorklogEndpoint(Closure $worklog): void
{
    Http::swap(new Illuminate\Http\Client\Factory());
    Http::preventStrayRequests();
    Http::fake([
        'td.test/api/1.0/activity/worklog*' => fn(Request $request) => $worklog(tdQuery($request)),
        'td.test/api/1.0/login'             => Http::response(['data' => ['token' => 'login-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
    ]);
}

/** @param list<array<string, mixed>> $rows */
function tdWorklogResponse(array $rows): Illuminate\Http\Client\Response | GuzzleHttp\Promise\PromiseInterface
{
    return Http::response(['data' => [$rows]]);
}

/** @return list<array{string, string}> the [from, to] dates the entities job adds as window jobs */
function plannedWindows(Organization $organization, TimeDoctorConnection $connection, ?string $startDate): array
{
    Http::fake([
        'td.test/api/1.0/users*'    => Http::response(['data' => []]),
        'td.test/api/1.0/projects*' => Http::response(['data' => []]),
        'td.test/api/1.0/tasks*'    => Http::response(['data' => []]),
    ]);

    $organization->run(fn() => $connection->update(['import_start_date' => $startDate]));

    [$job, $batch] = new ImportTimeDoctorEntities($organization)->withFakeBatch();

    $organization->run(fn() => resolve(Dispatcher::class)->dispatchNow($job));

    return array_map(
        fn(ImportTimeDoctorWorklogWindow $window): array => [$window->startsOn(), $window->endsOn()],
        $batch->added,
    );
}

test('windows begin at the chosen start date', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkTimeDoctorUsers($organization, ['u1']);

    $windows = plannedWindows($organization, $connection, '2026-10-20');

    expect($windows)->toHaveCount(4)
        ->and($windows[0])->toBe(['2026-10-20', '2026-10-26'])
        ->and($windows[3][1])->toBe('2026-11-10');
});

test('without a start date windows begin at the configured history start or the previous year', function (?string $configured, string $expected): void {
    config(['services.time_doctor.history_start' => $configured]);
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkTimeDoctorUsers($organization, ['u1']);

    expect(plannedWindows($organization, $connection, null)[0][0])->toBe($expected);
})->with([
    'configured' => ['2026-09-01', '2026-09-01'],
    'default'    => [null, '2025-01-01'],
]);

test('a multi-week history fans out into one request per user and week and the batch total grows', function (): void {
    $users     = 3;
    $startDate = '2026-09-14';

    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();

    linkTimeDoctorUsers($organization, array_map(fn(int $i) => "u{$i}", range(1, $users)));
    fakeWorklogEndpoint(fn() => tdWorklogResponse([]));

    $connection = $this->runTimeDoctorEntities($organization, $connection, $startDate);

    $expectedPerUser = (int) ceil((CarbonImmutable::parse('2026-11-10')->diffInDays($startDate, true) + 1) / 7);
    $requests        = tdWorklogRequests();
    $perUser         = collect($requests)->groupBy(fn(Request $request) => tdQuery($request)['user'])->map->count();
    $batch           = $connection->importBatch();

    expect($requests)->toHaveCount($users * $expectedPerUser)
        ->and($perUser)->toHaveCount($users)
        ->and($perUser->unique()->values()->all())->toBe([$expectedPerUser])
        ->and(collect($requests)->map(fn(Request $r) => tdQuery($r)['user'] . tdQuery($r)['from'])->unique())->toHaveCount($users * $expectedPerUser)
        ->and($batch->totalJobs)->toBe(1 + $users * $expectedPerUser)
        ->and($batch->failedJobs)->toBe(0)
        ->and($connection->importIsRunning())->toBeFalse();
});

test('one user failing does not stop the others and is listed', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkTimeDoctorUsers($organization, ['u1', 'u2']);
    fakeWorklogEndpoint(fn(array $query) => $query['user'] === 'u2'
        ? Http::response(['message' => 'forbidden'], 403)
        : tdWorklogResponse([['userId' => 'u1', 'start' => '2026-11-03T09:00:00Z', 'time' => 3600, 'mode' => 'computer']]));

    $connection = $this->runTimeDoctorEntities($organization, $connection, '2026-11-02');
    $summary    = $connection->import_summary;

    expect($organization->run(fn() => TimeEntry::query()->count()))->toBe(1)
        ->and($summary['failed']['items'])->toHaveCount(2)
        ->and($summary['failed']['items'][0])->toMatchArray(['entity' => 'time_entry', 'externalId' => 'u2', 'timeDoctorUserId' => 'u2', 'startsOn' => '2026-11-02', 'endsOn' => '2026-11-08'])
        ->and($summary['failed']['items'][0]['reason'])->not->toBe('')
        ->and($summary['counts']['time_entry'])->toEqual(['created' => 1, 'updated' => 0, 'skipped' => 0, 'failed' => 2])
        ->and($connection->importBatch()->failedJobs)->toBe(2)
        ->and($connection->credentialsAreStored())->toBeTrue();
});

test('a rate limit is retried with a backoff and listed, and a later run imports that window', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkTimeDoctorUsers($organization, ['u1']);
    fakeWorklogEndpoint(fn() => Http::response([], 429, ['Retry-After' => '45']));

    $failedRun = $this->runTimeDoctorEntities($organization, $connection, '2026-11-09')->import_summary;

    expect(tdWorklogRequests())->toHaveCount(3)
        ->and($failedRun['failed']['items'][0]['reason'])->toContain('Time Doctor is unavailable (status 429)')
        ->and($organization->run(fn() => TimeEntry::query()->count()))->toBe(0);

    fakeWorklogEndpoint(fn() => tdWorklogResponse([['userId' => 'u1', 'start' => '2026-11-09T09:00:00Z', 'time' => 3600, 'mode' => 'computer']]));

    $rerun = $this->runTimeDoctorEntities($organization, $connection, '2026-11-09')->import_summary;

    expect($rerun['counts']['time_entry'])->toEqual(['created' => 1, 'updated' => 0, 'skipped' => 0, 'failed' => 0])
        ->and($organization->run(fn() => TimeEntry::query()->count()))->toBe(1);
});

test('a 401 inside a window logs in again on each retry and then lists that window only', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkTimeDoctorUsers($organization, ['u1']);
    fakeWorklogEndpoint(fn() => Http::response(['message' => 'expired'], 401));

    $summary = $this->runTimeDoctorEntities($organization, $connection, '2026-11-09')->import_summary;
    $logins  = Http::recorded(fn(Request $request) => parse_url($request->url(), PHP_URL_PATH) === '/api/1.0/login')->count();

    expect($logins)->toBe(2)
        ->and($summary['failed']['items'])->toHaveCount(1)
        ->and($summary['failed']['items'][0]['reason'])->toBe('The Time Doctor token is invalid or expired. Log in again.');
});

test('a window of an unlinked time doctor user is listed and asks Time Doctor nothing', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    $organization->run(fn() => $connection->update(['import_started_by_user_id' => $connection->connected_by_user_id]));
    fakeWorklogEndpoint(fn() => tdWorklogResponse([]));

    [$job]        = new ImportTimeDoctorWorklogWindow($organization, 'ghost', CarbonImmutable::parse('2026-11-02'), CarbonImmutable::parse('2026-11-08'))->withFakeBatch();
    $job->batchId = 'unlinked-batch';
    $organization->run(fn() => resolve(Dispatcher::class)->dispatchNow($job));

    $failed = new TimeDoctorImportReport('unlinked-batch')->snapshot()['failed'];

    expect($failed['items'][0]['reason'])->toBe('The Time Doctor user is no longer linked to a member.')
        ->and($failed['items'][0]['externalId'])->toBe('ghost')
        ->and(tdWorklogRequests())->toBeEmpty();
});

test('a window job that exhausts its attempts lists only its window', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();

    [$job]        = new ImportTimeDoctorWorklogWindow($organization, 'u1', CarbonImmutable::parse('2026-11-02'), CarbonImmutable::parse('2026-11-08'))->withFakeBatch();
    $job->batchId = 'exhausted-batch';
    $organization->run(fn() => $job->failed(null));

    $failed = new TimeDoctorImportReport('exhausted-batch')->snapshot();

    expect($failed['counts']['time_entry']['failed'])->toBe(1)
        ->and($failed['failed']['items'][0]['reason'])->toBe('The worklog for this week could not be imported.')
        ->and($failed['failed']['items'][0]['startsOn'])->toBe('2026-11-02');
});
