<?php

declare(strict_types = 1);

namespace App\Actions\TimeDoctor\Import;

use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;

interface ImportsTimeDoctorPhase
{
    /**
     * Idempotent. Page and transport errors propagate; per-record errors go to the recorder.
     *
     * @throws TimeDoctorException
     */
    public function handle(TimeDoctorImport $import, TimeDoctorConnection $connection, string $token, TimeDoctorImportRecorder $recorder): void;
}
