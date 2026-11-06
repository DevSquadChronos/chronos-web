<?php

declare(strict_types = 1);

namespace App\Actions\TimeDoctor\Import;

use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRetryableException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorTokenExpiredException;

class RunTimeDoctorImportPhase
{
    public function __construct(
        private readonly ResolveTimeDoctorToken $resolveToken,
        private readonly FinalizeTimeDoctorImport $finalize,
    ) {}

    /**
     * Runs the import's current phase and advances the pointer.
     *
     * @return bool true when more phases remain and the next one should be queued
     *
     * @throws TimeDoctorRetryableException the caller releases the job and the phase re-runs later
     */
    public function handle(TimeDoctorImport $import): bool
    {
        if ($import->isFinished()) {
            return false;
        }

        $import->update([
            'status'     => TimeDoctorImportStatus::Running,
            'started_at' => $import->started_at ?? now(),
        ]);

        $phase = $import->current_phase;

        if (!$phase instanceof TimeDoctorImportPhase) {
            $this->finalize->complete($import);

            return false;
        }

        $connection = $import->connection;

        if (!$connection instanceof TimeDoctorConnection || !$connection->credentialsAreStored()) {
            $this->finalize->fail($import, __('The Time Doctor credentials are no longer stored. Reconnect Time Doctor and resume the import.'));

            return false;
        }

        try {
            $this->runPhase($import, $connection, $phase);
        } catch (TimeDoctorRetryableException $exception) {
            throw $exception;
        } catch (TimeDoctorException $exception) {
            $this->finalize->fail($import, $exception->getMessage());

            return false;
        }

        $next = TimeDoctorImportPhases::after($phase);

        $import->update([
            'current_phase'   => $next,
            'completed_steps' => $import->completed_steps + 1,
        ]);

        if (!$next instanceof TimeDoctorImportPhase) {
            $this->finalize->complete($import);

            return false;
        }

        return true;
    }

    /** @throws TimeDoctorException */
    private function runPhase(TimeDoctorImport $import, TimeDoctorConnection $connection, TimeDoctorImportPhase $phase): void
    {
        $token = $this->resolveToken->handle($connection);

        try {
            $this->runImporter($import, $connection, $phase, $token);
        } catch (TimeDoctorTokenExpiredException) {
            $this->runImporter($import, $connection, $phase, $this->resolveToken->refresh($connection));
        }
    }

    /** @throws TimeDoctorException */
    private function runImporter(TimeDoctorImport $import, TimeDoctorConnection $connection, TimeDoctorImportPhase $phase, string $token): void
    {
        $recorder = TimeDoctorImportRecorder::begin($import, $phase);

        try {
            TimeDoctorImportPhases::importerFor($phase)->handle($import, $connection, $token, $recorder);
        } finally {
            $recorder->flush();
        }
    }
}
