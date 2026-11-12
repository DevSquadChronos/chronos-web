<?php

declare(strict_types = 1);

namespace Tests\Concerns;

use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Import\StartTimeDoctorImport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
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
     * after its login; every endpoint the test did not fake answers with an empty company. The batch runs on the database
     * queue with a real worker, so retries, `failed()` hooks and failure isolation behave as in production. Returns the
     * connection, whose `import_summary` holds what the batch reported.
     */
    protected function runTimeDoctorEntities(Organization $organization, TimeDoctorConnection $connection, ?string $startDate = '2026-11-10'): TimeDoctorConnection
    {
        config(['queue.default' => 'database']);

        Http::fake([
            'td.test/api/1.0/users*'            => Http::response(['data' => []]),
            'td.test/api/1.0/projects*'         => Http::response(['data' => []]),
            'td.test/api/1.0/tasks*'            => Http::response(['data' => []]),
            'td.test/api/1.0/activity/worklog*' => Http::response(['data' => [[]]]),
        ]);

        $organization->run(function () use ($organization, $connection, $startDate): void {
            $connection->update(['import_started_by_user_id' => $connection->connected_by_user_id, 'import_start_date' => $startDate]);

            $batch = resolve(StartTimeDoctorImport::class)->queueBatch($organization);

            $connection->update(['import_batch_id' => $batch->id]);
        });

        $this->drainTimeDoctorQueue();

        return $organization->run(fn(): TimeDoctorConnection => TimeDoctorConnection::query()->firstOrFail());
    }

    /**
     * Starts a whole import and works the queue off, so all four endpoints must be faked.
     * Defaults to a recent start date: a null one means a year of history, i.e. ~100 windows per user.
     */
    protected function runTimeDoctorImport(Organization $organization, User $starter, ?string $startDate = '2026-11-01'): TimeDoctorConnection
    {
        config(['queue.default' => 'database']);

        $organization->run(fn() => resolve(StartTimeDoctorImport::class)->handle($starter, $startDate === null ? null : CarbonImmutable::parse($startDate)));

        $this->drainTimeDoctorQueue();

        return $organization->run(fn(): TimeDoctorConnection => TimeDoctorConnection::query()->firstOrFail());
    }

    /**
     * Works the long-timeout queue, and the urgent one the progress broadcasts go to, until both are empty, moving the clock
     * past each retry backoff. The worker runs inside the test process, whose memory is the whole loaded suite, so the
     * default 128 MB limit would stop it after every job.
     */
    protected function drainTimeDoctorQueue(): void
    {
        for ($round = 0; $round < 5; $round++) {
            Artisan::call('queue:work', ['connection' => 'database', '--queue' => 'long-timeout,urgent-notification', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => PHP_INT_MAX]);

            if (!DB::table('jobs')->exists()) {
                return;
            }

            $this->travel(10)->minutes();
        }

        $this->assertFalse(DB::table('jobs')->exists(), 'The Time Doctor import queue was not drained: ' . DB::table('jobs')->count() . ' jobs left.');
    }
}
