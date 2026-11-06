<?php

declare(strict_types = 1);

namespace App\Actions\TimeDoctor;

use App\Actions\TimeDoctor\Import\TimeDoctorImportPhases;
use App\Enums\TimeDoctorImportStatus;
use App\Jobs\RunTimeDoctorImportJob;
use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Models\User;
use App\Services\TimeDoctor\Exceptions\TimeDoctorImportRejected;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class StartTimeDoctorImport
{
    /** @throws TimeDoctorImportRejected */
    public function start(User $user, ?CarbonInterface $startDate): TimeDoctorImport
    {
        $import = DB::transaction(function () use ($user, $startDate): TimeDoctorImport {
            $connection = $this->lockedConnection();

            return TimeDoctorImport::query()->create([
                'time_doctor_connection_id' => $connection->id,
                'started_by_user_id'        => $user->id,
                'start_date'                => $startDate?->toDateString(),
                'status'                    => TimeDoctorImportStatus::Pending,
                'current_phase'             => TimeDoctorImportPhases::first(),
                'total_steps'               => count(TimeDoctorImportPhases::ordered()),
                'completed_steps'           => 0,
            ]);
        });

        $this->dispatch($import);

        return $import;
    }

    /** @throws TimeDoctorImportRejected */
    public function resume(TimeDoctorImport $import): TimeDoctorImport
    {
        DB::transaction(function () use ($import): void {
            $this->lockedConnection();

            $import->refresh();

            if ($import->status !== TimeDoctorImportStatus::Failed) {
                throw TimeDoctorImportRejected::notResumable();
            }

            $import->update([
                'status'      => TimeDoctorImportStatus::Pending,
                'last_error'  => null,
                'finished_at' => null,
            ]);
        });

        $this->dispatch($import);

        return $import;
    }

    /**
     * The connection row is unique per organization, so locking it serializes concurrent starts.
     *
     * @throws TimeDoctorImportRejected
     */
    private function lockedConnection(): TimeDoctorConnection
    {
        $connection = TimeDoctorConnection::query()->lockForUpdate()->first();

        if (!$connection instanceof TimeDoctorConnection) {
            throw TimeDoctorImportRejected::notConnected();
        }

        if (!$connection->credentialsAreStored()) {
            throw TimeDoctorImportRejected::credentialsMissing();
        }

        $active = TimeDoctorImport::query()
            ->whereIn('status', [TimeDoctorImportStatus::Pending->value, TimeDoctorImportStatus::Running->value])
            ->exists();

        if ($active) {
            throw TimeDoctorImportRejected::alreadyRunning();
        }

        return $connection;
    }

    private function dispatch(TimeDoctorImport $import): void
    {
        /** @var Organization $organization */
        $organization = tenant();

        RunTimeDoctorImportJob::dispatch($organization, $import->id);
    }
}
