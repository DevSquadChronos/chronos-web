<?php

declare(strict_types = 1);

use App\Enums\TimeDoctorImportItemOutcome;
use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Enums\TimeDoctorImportWindowStatus;
use App\Models\Organization;
use App\Models\TimeDoctorImport;
use App\Models\TimeDoctorImportItem;
use App\Models\TimeDoctorImportWindow;
use App\Models\TimeEntry;
use App\Services\TimeDoctor\Actions\ResumeTimeDoctorImport;
use App\Services\TimeDoctor\Jobs\ImportTimeDoctorWorklogWindowJob;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    setUpTimeDoctorImport();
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
 * Imports the given users (no worklog windows yet), then leaves an import running at the worklog phase.
 *
 * @param list<string> $userIds
 *
 * @return array{0: Organization, 1: App\Models\User, 2: TimeDoctorImport}
 */
function importAtWorklogPhase(array $userIds = ['u1'], string $startDate = '2026-11-02'): array
{
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();

    fakeTimeDoctorCompany(['users' => array_map(fn(string $id) => tdUserRow($id, "{$id}@example.com", strtoupper($id)), $userIds)]);
    runTimeDoctorImport($organization, $owner, '2026-11-11');

    $organization->run(fn() => $connection->refresh()->update(['email' => 'a@b.com', 'password' => 'secret', 'status' => 'connected']));

    $import = $organization->run(fn() => TimeDoctorImport::factory()->running()->create([
        'time_doctor_connection_id' => $connection->id,
        'started_by_user_id'        => $owner->id,
        'start_date'                => $startDate,
        'current_phase'             => TimeDoctorImportPhase::Worklogs,
        'completed_steps'           => 3,
        'total_steps'               => 5,
    ]));

    return [$organization, $owner, $import];
}

/** @param Closure(array<string, string>): Illuminate\Http\Client\PromiseInterface|GuzzleHttp\Promise\PromiseInterface $worklog */
/** @param list<array<string, mixed>> $users */
function fakeWorklogEndpoint(Closure $worklog, array $users = []): void
{
    Http::swap(new Illuminate\Http\Client\Factory());
    Http::preventStrayRequests();
    Http::fake(function (Request $request) use ($worklog, $users) {
        return match (parse_url($request->url(), PHP_URL_PATH)) {
            '/api/1.0/login'            => Http::response(['data' => ['token' => 'fresh-token', 'expiresAt' => now()->addDay()->toIso8601String()]]),
            '/api/1.0/users'            => Http::response(['data' => $users]),
            '/api/1.0/activity/worklog' => $worklog(tdQuery($request)),
            default                     => Http::response(['data' => []]),
        };
    });
}

function tdWorklogResponse(array $rows): Illuminate\Http\Client\Response | GuzzleHttp\Promise\PromiseInterface
{
    return Http::response(['data' => [$rows]]);
}

test('windows begin at the chosen start date', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(['users' => [tdUserRow('u1', 'a@example.com', 'A')]]);

    runTimeDoctorImport($organization, $owner, '2026-10-20');

    $windows = $organization->run(fn() => TimeDoctorImportWindow::query()->orderBy('starts_on')->get());

    expect($windows->first()?->starts_on->toDateString())->toBe('2026-10-20')
        ->and($windows->first()?->ends_on->toDateString())->toBe('2026-10-26')
        ->and($windows->last()?->ends_on->toDateString())->toBe('2026-11-10')
        ->and($windows)->toHaveCount(4);
});

test('without a start date windows begin at the configured history start or the previous year', function (?string $configured, string $expected) {
    config(['services.time_doctor.history_start' => $configured]);
    [$organization, $owner] = connectedTimeDoctorOrganization();
    fakeTimeDoctorCompany(['users' => [tdUserRow('u1', 'a@example.com', 'A')]]);

    runTimeDoctorImport($organization, $owner);

    expect($organization->run(fn() => TimeDoctorImportWindow::query()->min('starts_on')))->toBe($expected);
})->with([
    'configured' => ['2026-09-01', '2026-09-01'],
    'default'    => [null, '2025-01-01'],
]);

test('two years of fifty users fan out into one request per user and week', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    $ids                    = array_map(fn(int $i) => "u{$i}", range(1, 50));

    fakeTimeDoctorCompany(['users' => array_map(fn(string $id) => tdUserRow($id, "{$id}@example.com", $id), $ids)]);

    $import = runTimeDoctorImport($organization, $owner, '2024-11-11');

    $expectedPerUser = (int) ceil((CarbonImmutable::parse('2026-11-10')->diffInDays('2024-11-11', true) + 1) / 7);
    $requests        = tdWorklogRequests();
    $perUser         = collect($requests)->groupBy(fn(Request $request) => tdQuery($request)['user'])->map->count();

    expect($import->status)->toBe(TimeDoctorImportStatus::Completed)
        ->and($organization->run(fn() => TimeDoctorImportWindow::query()->count()))->toBe(50 * $expectedPerUser)
        ->and($organization->run(fn() => TimeDoctorImportWindow::query()->where('status', TimeDoctorImportWindowStatus::Done)->count()))->toBe(50 * $expectedPerUser)
        ->and($requests)->toHaveCount(50 * $expectedPerUser)
        ->and($perUser)->toHaveCount(50)
        ->and($perUser->unique()->values()->all())->toBe([$expectedPerUser])
        ->and(collect($requests)->map(fn(Request $r) => tdQuery($r)['user'] . tdQuery($r)['from'])->unique())->toHaveCount(50 * $expectedPerUser);
});

test('a resumed import fetches only windows that are not done', function () {
    [$organization, $owner, $import] = importAtWorklogPhase();

    $organization->run(function () use ($import): void {
        TimeDoctorImportWindow::factory()->done()->create(['time_doctor_import_id' => $import->id, 'time_doctor_user_id' => 'u1', 'starts_on' => '2026-11-02', 'ends_on' => '2026-11-08', 'created' => 4]);
        TimeDoctorImportWindow::factory()->failed('boom')->create(['time_doctor_import_id' => $import->id, 'time_doctor_user_id' => 'u1', 'starts_on' => '2026-11-09', 'ends_on' => '2026-11-10', 'failed' => 1]);
        $import->update(['status' => TimeDoctorImportStatus::Failed, 'last_error' => 'boom']);
    });

    fakeWorklogEndpoint(fn() => tdWorklogResponse([tdWorklogRow('u1', '2026-11-09T09:00:00Z', 3600)]));

    $organization->run(fn() => resolve(ResumeTimeDoctorImport::class)->handle($import));

    $requests = tdWorklogRequests();
    $import   = $organization->run(fn() => $import->fresh());

    expect($requests)->toHaveCount(1)
        ->and(tdQuery($requests[0])['from'])->toBe('2026-11-09T00:00:00Z')
        ->and($import->status)->toBe(TimeDoctorImportStatus::Completed)
        ->and($import->summary['worklogs'])->toEqual(['created' => 5, 'updated' => 0, 'skipped' => 0, 'failed' => 0])
        ->and($organization->run(fn() => TimeDoctorImportWindow::query()->count()))->toBe(2);
});

test('one user failing does not stop the others and is listed', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    fakeWorklogEndpoint(fn(array $query) => $query['user'] === 'u2'
        ? Http::response(['message' => 'forbidden'], 403)
        : tdWorklogResponse([tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600)]), [tdUserRow('u1', 'a@example.com', 'A'), tdUserRow('u2', 'b@example.com', 'B')]);

    $import = runTimeDoctorImport($organization, $owner, '2026-11-02');

    $failed     = $organization->run(fn() => TimeDoctorImportItem::query()->where('outcome', TimeDoctorImportItemOutcome::Failed)->orderBy('id')->get());
    $connection = $organization->run(fn() => App\Models\TimeDoctorConnection::query()->first());

    expect($import->status)->toBe(TimeDoctorImportStatus::CompletedWithFailures)
        ->and($organization->run(fn() => TimeEntry::query()->count()))->toBe(1)
        ->and($failed)->toHaveCount(2)
        ->and($failed[0]->external_id)->toBe('u2')
        ->and($failed[0]->context)->toMatchArray(['time_doctor_user_id' => 'u2', 'starts_on' => '2026-11-02', 'ends_on' => '2026-11-08'])
        ->and($failed[0]->reason)->not->toBe('')
        ->and($failed[0]->time_doctor_import_window_id)->not->toBeNull()
        ->and($import->summary['worklogs'])->toEqual(['created' => 1, 'updated' => 0, 'skipped' => 0, 'failed' => 2])
        ->and($connection->credentialsAreStored())->toBeFalse();
});

test('a rate limit releases the window job and a later run imports it', function () {
    [$organization, $owner, $import] = importAtWorklogPhase();
    $window                          = $organization->run(fn() => TimeDoctorImportWindow::factory()->create(['time_doctor_import_id' => $import->id, 'time_doctor_user_id' => 'u1', 'starts_on' => '2026-11-02', 'ends_on' => '2026-11-08']));

    fakeWorklogEndpoint(fn() => Http::response([], 429, ['Retry-After' => '45']));

    $job = (new ImportTimeDoctorWorklogWindowJob($organization, $import->id, $window->id))->withFakeQueueInteractions();
    $organization->run(fn() => resolve(Dispatcher::class)->dispatchNow($job));

    $job->assertReleased(delay: 45);

    expect($organization->run(fn() => $window->fresh()->status))->toBe(TimeDoctorImportWindowStatus::Pending);

    fakeWorklogEndpoint(fn() => tdWorklogResponse([tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600)]));
    $organization->run(fn() => resolve(Dispatcher::class)->dispatchNow(new ImportTimeDoctorWorklogWindowJob($organization, $import->id, $window->id)));

    $import = $organization->run(fn() => $import->fresh());

    expect($import->status)->toBe(TimeDoctorImportStatus::Completed)
        ->and($organization->run(fn() => TimeEntry::query()->count()))->toBe(1)
        ->and($organization->run(fn() => $window->fresh()->attempts))->toBe(2);
});

test('a 401 inside a window logs in again once', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();
    $served                 = 0;

    fakeWorklogEndpoint(function () use (&$served) {
        return $served++ === 0
            ? Http::response(['message' => 'expired'], 401)
            : tdWorklogResponse([tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600)]);
    }, [tdUserRow('u1', 'a@example.com', 'A')]);

    $import = runTimeDoctorImport($organization, $owner, '2026-11-02');

    $logins = Http::recorded(fn(Request $request) => parse_url($request->url(), PHP_URL_PATH) === '/api/1.0/login')->count();

    expect($import->status)->toBe(TimeDoctorImportStatus::Completed)
        ->and($logins)->toBe(1)
        ->and($organization->run(fn() => TimeEntry::query()->count()))->toBe(1);
});

test('failing credentials on re-login fail the whole import', function () {
    [$organization, $owner, $import] = importAtWorklogPhase();
    $organization->run(fn() => TimeDoctorImportWindow::factory()->create(['time_doctor_import_id' => $import->id, 'time_doctor_user_id' => 'u1', 'starts_on' => '2026-11-02', 'ends_on' => '2026-11-08']));

    Http::swap(new Illuminate\Http\Client\Factory());
    Http::preventStrayRequests();
    Http::fake([
        'td.test/api/1.0/activity/worklog*' => Http::response(['message' => 'expired'], 401),
        'td.test/api/1.0/login'             => Http::response(['message' => 'invalid'], 401),
    ]);

    $organization->run(fn() => resolve(Dispatcher::class)->dispatchNow(new ImportTimeDoctorWorklogWindowJob($organization, $import->id, $organization->run(fn() => TimeDoctorImportWindow::query()->value('id')))));

    $import = $organization->run(fn() => $import->fresh());

    expect($import->status)->toBe(TimeDoctorImportStatus::Failed)
        ->and($import->current_phase)->toBe(TimeDoctorImportPhase::Worklogs)
        ->and($import->last_error)->toBe('The Time Doctor email or password is incorrect.');
});

test('a window job that exhausts its attempts fails only its window and the import finishes', function () {
    [$organization, $owner, $import] = importAtWorklogPhase();
    $window                          = $organization->run(fn() => TimeDoctorImportWindow::factory()->create(['time_doctor_import_id' => $import->id, 'time_doctor_user_id' => 'u1', 'starts_on' => '2026-11-02', 'ends_on' => '2026-11-08']));

    (new ImportTimeDoctorWorklogWindowJob($organization, $import->id, $window->id))->failed(null);

    $import = $organization->run(fn() => $import->fresh());

    expect($organization->run(fn() => $window->fresh()->status))->toBe(TimeDoctorImportWindowStatus::Failed)
        ->and($import->status)->toBe(TimeDoctorImportStatus::CompletedWithFailures);
});

test('a window of an unlinked time doctor user fails that window only', function () {
    [$organization, $owner, $import] = importAtWorklogPhase();
    $window                          = $organization->run(fn() => TimeDoctorImportWindow::factory()->create(['time_doctor_import_id' => $import->id, 'time_doctor_user_id' => 'ghost', 'starts_on' => '2026-11-02', 'ends_on' => '2026-11-08']));

    fakeWorklogEndpoint(fn() => tdWorklogResponse([]));
    $organization->run(fn() => resolve(Dispatcher::class)->dispatchNow(new ImportTimeDoctorWorklogWindowJob($organization, $import->id, $window->id)));

    expect($organization->run(fn() => $window->fresh()->last_error))->toBe('The Time Doctor user is no longer linked to a member.')
        ->and(tdWorklogRequests())->toBeEmpty();
});

test('a retried job of an already written window still moves the import on', function () {
    [$organization, $owner, $import] = importAtWorklogPhase();
    $window                          = $organization->run(fn() => TimeDoctorImportWindow::factory()->done()->create(['time_doctor_import_id' => $import->id, 'time_doctor_user_id' => 'u1', 'starts_on' => '2026-11-02', 'ends_on' => '2026-11-08', 'created' => 2]));

    fakeWorklogEndpoint(fn() => tdWorklogResponse([]));
    $organization->run(fn() => resolve(Dispatcher::class)->dispatchNow(new ImportTimeDoctorWorklogWindowJob($organization, $import->id, $window->id)));

    $import = $organization->run(fn() => $import->fresh());

    expect($import->status)->toBe(TimeDoctorImportStatus::Completed)
        ->and($import->summary['worklogs'])->toEqual(['created' => 2, 'updated' => 0, 'skipped' => 0, 'failed' => 0])
        ->and(tdWorklogRequests())->toBeEmpty();
});

test('a second job for a window that is being imported is dropped', function () {
    [$organization, $owner, $import] = importAtWorklogPhase();
    $window                          = $organization->run(fn() => TimeDoctorImportWindow::factory()->create(['time_doctor_import_id' => $import->id, 'time_doctor_user_id' => 'u1', 'starts_on' => '2026-11-02', 'ends_on' => '2026-11-08']));

    fakeWorklogEndpoint(fn() => tdWorklogResponse([tdWorklogRow('u1', '2026-11-03T09:00:00Z', 3600)]));

    $job  = new ImportTimeDoctorWorklogWindowJob($organization, $import->id, $window->id);
    $lock = Illuminate\Support\Facades\Cache::lock($job->middleware()[0]->getLockKey($job), 60);
    $lock->get();

    $organization->run(fn() => ImportTimeDoctorWorklogWindowJob::dispatchSync($organization, $import->id, $window->id));

    expect(tdWorklogRequests())->toBeEmpty()
        ->and($organization->run(fn() => $window->fresh()->status))->toBe(TimeDoctorImportWindowStatus::Pending);

    $lock->release();
});

test('a failed window drops its skipped count together with its skipped items', function () {
    [$organization, $owner, $import] = importAtWorklogPhase();
    $window                          = $organization->run(fn() => TimeDoctorImportWindow::factory()->create(['time_doctor_import_id' => $import->id, 'time_doctor_user_id' => 'u1', 'starts_on' => '2026-11-02', 'ends_on' => '2026-11-08', 'skipped' => 3]));

    (new ImportTimeDoctorWorklogWindowJob($organization, $import->id, $window->id))->failed(null);

    expect($organization->run(fn() => $import->fresh()->summary['worklogs']))->toEqual(['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 1]);
});
