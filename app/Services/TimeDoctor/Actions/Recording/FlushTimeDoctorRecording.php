<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Recording;

use App\Models\TimeDoctorImportWindow;
use App\Services\TimeDoctor\DTO\TimeDoctorImportRecording;

class FlushTimeDoctorRecording
{
    public function handle(TimeDoctorImportRecording $recording): void
    {
        if ($recording->window instanceof TimeDoctorImportWindow) {
            $recording->window->forceFill($recording->counts)->save();
            $recording->unflushed = 0;

            return;
        }

        $summary                           = $recording->import->summary ?? [];
        $summary[$recording->phase->value] = $recording->counts;

        $recording->import->summary = $summary;
        $recording->import->save();
        $recording->unflushed = 0;
    }
}
