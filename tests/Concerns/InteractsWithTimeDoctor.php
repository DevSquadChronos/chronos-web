<?php

declare(strict_types = 1);

namespace Tests\Concerns;

use App\Enums\TimeDoctorImportPhase;
use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Import\RunTimeDoctorImportPhase;
use App\Services\TimeDoctor\Actions\Import\StartTimeDoctorImport;
use Carbon\CarbonImmutable;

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

    /** Runs a single phase of a fresh import, so only that phase's endpoint has to be faked. */
    protected function runTimeDoctorPhase(Organization $organization, TimeDoctorConnection $connection, TimeDoctorImportPhase $phase, ?string $startDate = null): TimeDoctorImport
    {
        return $organization->run(function () use ($connection, $phase, $startDate): TimeDoctorImport {
            $import = TimeDoctorImport::factory()->running()->create([
                'time_doctor_connection_id' => $connection->id,
                'start_date'                => $startDate,
                'current_phase'             => $phase,
                'total_steps'               => TimeDoctorImportPhase::total(),
            ]);

            resolve(RunTimeDoctorImportPhase::class)->handle($import);

            return $import->refresh();
        });
    }

    /**
     * Runs every phase; the sync queue executes the whole import inline, so all four endpoints must be faked.
     * Defaults to a recent start date: a null one means a year of history, i.e. ~100 windows per user to run inline.
     */
    protected function runTimeDoctorImport(Organization $organization, User $starter, ?string $startDate = '2026-11-01'): TimeDoctorImport
    {
        return $organization->run(fn(): TimeDoctorImport => resolve(StartTimeDoctorImport::class)
            ->handle($starter, $startDate === null ? null : CarbonImmutable::parse($startDate))
            ->refresh());
    }
}
