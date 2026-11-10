<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Recording;

use App\Enums\TimeDoctorImportPhase;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\DTO\TimeDoctorImportRecording;

class StartTimeDoctorPhaseRecording
{
    /**
     * Starts an attempt of a phase. Skipped and failed records are recounted from scratch (their items
     * are dropped and re-recorded), while created and updated counts carry over from earlier attempts:
     * a record written by an earlier attempt reads as unchanged on the re-run and would otherwise vanish.
     */
    public function handle(TimeDoctorImport $import, TimeDoctorImportPhase $phase): TimeDoctorImportRecording
    {
        $import->items()
            ->where('entity', $phase->entity()->value)
            ->whereNull('time_doctor_import_window_id')
            ->delete();

        $previous = $import->summary[$phase->value] ?? [];

        return new TimeDoctorImportRecording(
            $import,
            $phase,
            created: (int) ($previous['created'] ?? 0),
            updated: (int) ($previous['updated'] ?? 0),
        );
    }
}
