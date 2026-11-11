<?php

declare(strict_types = 1);

namespace Tests\Concerns;

use App\Enums\TimeDoctorImportPhase;
use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Import\StartTimeDoctorImport;
use App\Services\TimeDoctor\Jobs\ImportTimeDoctorMemberships;
use App\Services\TimeDoctor\Jobs\ImportTimeDoctorWorklogs;
use App\Services\TimeDoctor\Jobs\ImportTimeDoctorWorklogWindow;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Bus\Dispatcher;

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
     * Runs a single phase of a fresh import, so only that phase's endpoint has to be faked. Each job runs on its own,
     * outside any chain, and a job that throws is left to its own `failed()` hook as on a worker, so one failing window
     * does not stop the others. Memberships follows the worklogs because it needs no requests and completes the import.
     */
    protected function runTimeDoctorPhase(Organization $organization, TimeDoctorConnection $connection, TimeDoctorImportPhase $phase, ?string $startDate = null): TimeDoctorImport
    {
        return $organization->run(function () use ($organization, $connection, $phase, $startDate): TimeDoctorImport {
            $import = TimeDoctorImport::factory()->running()->create([
                'time_doctor_connection_id' => $connection->id,
                'start_date'                => $startDate,
                'current_phase'             => $phase,
                'total_steps'               => TimeDoctorImportPhase::total(),
            ]);

            if ($phase !== TimeDoctorImportPhase::Worklogs) {
                rescue(fn() => ($phase->job())::dispatchSync($organization, $import->id), report: false);
            }

            if ($phase === TimeDoctorImportPhase::Worklogs) {
                // Planning only: dispatching it would also run its window batch inline, as part of the chain.
                $this->runTimeDoctorJob($organization, new ImportTimeDoctorWorklogs($organization, $import->id));

                foreach ($import->windows()->pluck('id') as $windowId) {
                    rescue(fn() => ImportTimeDoctorWorklogWindow::dispatchSync($organization, $import->id, (int) $windowId), report: false);
                }

                rescue(fn() => ImportTimeDoctorMemberships::dispatchSync($organization, $import->id), report: false);
            }

            return $import->refresh();
        });
    }

    /** Runs a job in-process, outside any chain, so its queue interactions can be asserted. */
    protected function runTimeDoctorJob(Organization $organization, object $job): void
    {
        $organization->run(fn() => resolve(Dispatcher::class)->dispatchNow($job));
    }

    /**
     * Runs every phase; the sync queue executes the whole import inline, so all four endpoints must be faked.
     * Defaults to a recent start date: a null one means a year of history, i.e. ~100 windows per user to run inline.
     */
    protected function runTimeDoctorImport(Organization $organization, User $starter, ?string $startDate = '2026-11-01'): TimeDoctorImport
    {
        return $organization->run(function () use ($starter, $startDate): TimeDoctorImport {
            // The sync queue rethrows what a worker would have recorded as a failed job.
            rescue(fn() => resolve(StartTimeDoctorImport::class)->handle($starter, $startDate === null ? null : CarbonImmutable::parse($startDate)), report: false);

            return TimeDoctorImport::query()->latest('id')->firstOrFail();
        });
    }
}
