<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Import;

use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Models\TimeDoctorImport;
use Illuminate\Support\Facades\Log;

class StartTimeDoctorImportPhase
{
    /**
     * Marks the import as running `$phase`; the earlier phases ran before it in the chain.
     * Null when the import is gone or already finished.
     */
    public function handle(int $importId, TimeDoctorImportPhase $phase): ?TimeDoctorImport
    {
        $import = TimeDoctorImport::query()->find($importId);

        if (!$import instanceof TimeDoctorImport || $import->isFinished()) {
            Log::warning('Time Doctor import phase skipped: missing or finished', ['import_id' => $importId, 'phase' => $phase->value]);

            return null;
        }

        $import->update([
            'status'          => TimeDoctorImportStatus::Running,
            'started_at'      => $import->started_at ?? now(),
            'current_phase'   => $phase,
            'completed_steps' => $phase->position(),
        ]);

        return $import;
    }
}
