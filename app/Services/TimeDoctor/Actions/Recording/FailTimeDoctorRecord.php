<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Recording;

use App\Enums\TimeDoctorImportItemOutcome;
use App\Services\TimeDoctor\DTO\TimeDoctorImportRecording;
use Illuminate\Support\Facades\Log;
use Throwable;

class FailTimeDoctorRecord
{
    public function __construct(private readonly CreateTimeDoctorImportItem $createItem) {}

    /** @param array<string, mixed> $context */
    public function handle(TimeDoctorImportRecording $recording, string $externalId, Throwable | string $reason, array $context = []): void
    {
        $recording->counts['failed']++;

        if ($reason instanceof Throwable) {
            Log::warning('Time Doctor import record failed', [
                'organization_id' => $recording->import->organization_id,
                'import_id'       => $recording->import->id,
                'entity'          => $recording->entity->value,
                'external_id'     => $externalId,
                'exception'       => $reason::class,
            ]);
        }

        $this->createItem->handle(
            $recording,
            TimeDoctorImportItemOutcome::Failed,
            $externalId,
            $reason instanceof Throwable ? __('The record could not be saved.') : $reason,
            $context,
        );
    }
}
