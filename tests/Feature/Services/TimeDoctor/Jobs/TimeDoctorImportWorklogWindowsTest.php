<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Import\TimeDoctorImportReport;
use App\Services\TimeDoctor\Jobs\ImportTimeDoctorWorklogWindow;
use App\Services\TimeDoctor\Jobs\PlanTimeDoctorWorklogWindows;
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
 * Links a member to each given Time Doctor user id, as the users step would have.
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

/** @return list<array{string, string}> the [from, to] dates the planning step adds as window jobs */
function plannedWindows(Organization $organization, TimeDoctorConnection $connection, ?string $startDate): array
{
    $organization->run(fn() => $connection->update(['import_start_date' => $startDate]));

    [$job, $batch] = new PlanTimeDoctorWorklogWindows($organization)->withFakeBatch();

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

test('without a start date windows begin a year back', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkTimeDoctorUsers($organization, ['u1']);

    expect(plannedWindows($organization, $connection, null)[0][0])->toBe('2025-11-10');
});

test('a start date older than a year is clamped to a year back', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    linkTimeDoctorUsers($organization, ['u1']);

    expect(plannedWindows($organization, $connection, '2024-01-01')[0][0])->toBe('2025-11-10');
});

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
        ->and($batch->totalJobs)->toBe(4 + $users * $expectedPerUser)
        ->and($batch->failedJobs)->toBe(0)
        ->and($connection->importIsRunning())->toBeFalse();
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
