<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Phases;

use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\DTO\TimeDoctorImportRecording;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;

interface ImportsTimeDoctorPhase
{
    /**
     * Idempotent. Page and transport errors propagate; per-record errors go to the recording actions.
     *
     * @throws TimeDoctorException
     */
    public function handle(TimeDoctorImport $import, TimeDoctorConnection $connection, string $token, TimeDoctorImportRecording $recording): void;
}
