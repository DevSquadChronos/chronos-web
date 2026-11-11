<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Import;

use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Exceptions\TimeDoctorCredentialsMissingException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use Illuminate\Support\Facades\Bus;

class QueueTimeDoctorImport
{
    /**
     * Checks the connection and logs in once, so no job has to deal with authentication and just reads the
     * stored token, then queues one job per phase, from the import's current phase to the last. A job runs only
     * when the one before it succeeded, so a failed phase stops the import where a resume can pick it up.
     * A connection that is not usable fails the import without queueing it.
     */
    public function handle(TimeDoctorImport $import): void
    {
        try {
            $connection = $import->connection;

            if (!$connection instanceof TimeDoctorConnection || !$connection->credentialsAreStored()) {
                throw TimeDoctorCredentialsMissingException::make();
            }

            $login = TimeDoctor::auth()->login((string) $connection->email, (string) $connection->password);

            $connection->forceFill([
                'token'            => $login->token,
                'token_expires_at' => $login->expiresAt,
            ])->save();
        } catch (TimeDoctorException $exception) {
            $import->update([
                'status'      => TimeDoctorImportStatus::Failed,
                'last_error'  => $exception->getMessage(),
                'finished_at' => now(),
            ]);

            return;
        }

        /** @var Organization $organization */
        $organization = tenant();
        $phase        = $import->current_phase ?? TimeDoctorImportPhase::first();

        Bus::chain(
            array_map(fn(TimeDoctorImportPhase $remaining) => new ($remaining->job())($organization, $import->id), $phase->remaining()),
        )->dispatch();
    }
}
