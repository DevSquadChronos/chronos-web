<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Recording;

use App\Enums\TimeDoctorImportPhase;
use App\Models\TimeDoctorImport;
use App\Models\TimeDoctorImportWindow;
use App\Services\TimeDoctor\DTO\TimeDoctorImportRecording;

class StartTimeDoctorWindowRecording
{
    /**
     * Starts an attempt of one worklog window. Counts live on the window row and follow the same
     * carry-over rule as {@see StartTimeDoctorPhaseRecording}; only this window's items are dropped
     * and re-recorded.
     */
    public function handle(TimeDoctorImport $import, TimeDoctorImportWindow $window): TimeDoctorImportRecording
    {
        $import->items()->where('time_doctor_import_window_id', $window->id)->delete();

        return new TimeDoctorImportRecording(
            $import,
            TimeDoctorImportPhase::Worklogs,
            created: $window->created,
            updated: $window->updated,
            window: $window,
        );
    }
}
