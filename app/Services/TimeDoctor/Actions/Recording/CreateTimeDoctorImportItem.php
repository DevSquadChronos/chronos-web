<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Recording;

use App\Enums\TimeDoctorImportItemOutcome;
use App\Services\TimeDoctor\DTO\TimeDoctorImportRecording;

class CreateTimeDoctorImportItem
{
    /** @param array<string, mixed> $context */
    public function handle(TimeDoctorImportRecording $recording, TimeDoctorImportItemOutcome $outcome, string $externalId, string $reason, array $context): void
    {
        $recording->import->items()->create([
            'time_doctor_import_window_id' => $recording->window?->id,
            'entity'                       => $recording->entity,
            'outcome'                      => $outcome,
            'external_id'                  => $externalId,
            'reason'                       => $reason,
            'context'                      => $context === [] ? null : $context,
        ]);
    }
}
