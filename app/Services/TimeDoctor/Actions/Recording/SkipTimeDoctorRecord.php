<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Recording;

use App\Enums\TimeDoctorImportItemOutcome;
use App\Services\TimeDoctor\DTO\TimeDoctorImportRecording;

class SkipTimeDoctorRecord
{
    /** @param array<string, mixed> $context */
    public function handle(TimeDoctorImportRecording $recording, string $externalId, string $reason, array $context = []): void
    {
        $recording->counts['skipped']++;

        $recording->addItem(TimeDoctorImportItemOutcome::Skipped, $externalId, $reason, $context);
    }
}
