<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions;

use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Enums\TimeDoctorImportWindowStatus;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRetryableException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorTokenExpiredException;
use App\Services\TimeDoctor\TimeDoctorImportPhases;
use App\Services\TimeDoctor\TimeDoctorImportRecorder;

class RunTimeDoctorImportPhase
{
    public function __construct(
        private readonly ResolveTimeDoctorToken $resolveToken,
        private readonly RefreshTimeDoctorToken $refreshToken,
        private readonly CompleteTimeDoctorImport $completeImport,
        private readonly FailTimeDoctorImport $failImport,
        private readonly AdvanceTimeDoctorImport $advanceImport,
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
            $this->completeImport->handle($import);

            return false;
        }

        $connection = $import->connection;

        if (!$connection instanceof TimeDoctorConnection || !$connection->credentialsAreStored()) {
            $this->failImport->handle($import, __('The Time Doctor credentials are no longer stored. Reconnect Time Doctor and resume the import.'));

            return false;
        }

        try {
            $importer = TimeDoctorImportPhases::importerFor($phase);

            if ($importer instanceof DispatchesTimeDoctorWindows) {
                $importer->dispatch($import);

                return $this->hasPendingWindows($import) ? false : $this->advanceImport->handle($import, $phase);
            }

            $this->runPhase($import, $connection, $phase, $importer);
        } catch (TimeDoctorRetryableException $exception) {
            throw $exception;
        } catch (TimeDoctorException $exception) {
            $this->failImport->handle($import, $exception->getMessage());

            return false;
        }

        return $this->advanceImport->handle($import, $phase);
    }

    /** Window jobs advance the import once the last one has finished. */
    private function hasPendingWindows(TimeDoctorImport $import): bool
    {
        return $import->windows()->where('status', TimeDoctorImportWindowStatus::Pending)->exists();
    }

    /** @throws TimeDoctorException */
    private function runPhase(TimeDoctorImport $import, TimeDoctorConnection $connection, TimeDoctorImportPhase $phase, ImportsTimeDoctorPhase $importer): void
    {
        $token = $this->resolveToken->handle($connection);

        try {
            $this->runImporter($import, $connection, $phase, $importer, $token);
        } catch (TimeDoctorTokenExpiredException) {
            $this->runImporter($import, $connection, $phase, $importer, $this->refreshToken->handle($connection));
        }
    }

    /** @throws TimeDoctorException */
    private function runImporter(TimeDoctorImport $import, TimeDoctorConnection $connection, TimeDoctorImportPhase $phase, ImportsTimeDoctorPhase $importer, string $token): void
    {
        $recorder = TimeDoctorImportRecorder::begin($import, $phase);

        try {
            $importer->handle($import, $connection, $token, $recorder);
        } finally {
            $recorder->flush();
        }
    }
}
