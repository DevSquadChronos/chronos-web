<?php

declare(strict_types = 1);

namespace Tests\Concerns;

use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Import\StartTimeDoctorImport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Database setup for the Time Doctor tests. It never touches HTTP: each test fakes only the endpoints it needs.
 */
trait InteractsWithTimeDoctor
{
    /** @return array{0: Organization, 1: User, 2: TimeDoctorConnection} */
    protected function connectedTimeDoctorOrganization(string $companyId = 'co1'): array
    {
        $owner        = User::factory()->withOrganization()->create();
        $organization = $owner->currentOrganization;
        $connection   = $organization->run(fn() => TimeDoctorConnection::factory()->create([
            'company_id'           => $companyId,
            'connected_by_user_id' => $owner->id,
        ]));

        return [$organization, $owner, $connection];
    }

    /**
     * Queues the import batch (users, projects, tasks, then the worklog windows) without logging in, as the start action does
     * after its login; every endpoint the test did not fake answers with an empty company. The batch runs on the sync queue, inline
     * with the dispatch, like every other job in the suite. Returns the
     * connection, whose `import_summary` holds what the batch reported.
     */
    protected function runTimeDoctorEntities(Organization $organization, TimeDoctorConnection $connection, ?string $startDate = '2026-11-10'): TimeDoctorConnection
    {
        Http::fake([
            'td.test/api/1.0/users*'            => Http::response(['data' => []]),
            'td.test/api/1.0/projects*'         => Http::response(['data' => []]),
            'td.test/api/1.0/tasks*'            => Http::response(['data' => []]),
            'td.test/api/1.0/activity/worklog*' => Http::response(['data' => [[]]]),
        ]);

        $organization->run(fn() => DB::transaction(function () use ($organization, $connection, $startDate): void {
            $connection->update(['import_started_by_user_id' => $connection->connected_by_user_id, 'import_start_date' => $startDate]);

            $batch = resolve(StartTimeDoctorImport::class)->queueBatch($organization);

            $connection->update(['import_batch_id' => $batch->id]);
        }));

        return $organization->run(fn(): TimeDoctorConnection => TimeDoctorConnection::query()->firstOrFail());
    }

    /**
     * Starts a whole import and works the queue off, so all four endpoints must be faked.
     * Defaults to a recent start date: a null one means a year of history, i.e. ~100 windows per user.
     */
    protected function runTimeDoctorImport(Organization $organization, User $starter, ?string $startDate = '2026-11-01'): TimeDoctorConnection
    {
        $organization->run(fn() => resolve(StartTimeDoctorImport::class)->handle($starter, $startDate === null ? null : CarbonImmutable::parse($startDate)));

        return $organization->run(fn(): TimeDoctorConnection => TimeDoctorConnection::query()->firstOrFail());
    }
}
