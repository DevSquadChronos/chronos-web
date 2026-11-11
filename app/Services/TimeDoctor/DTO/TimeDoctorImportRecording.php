<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\DTO;

use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorImportItemOutcome;
use App\Enums\TimeDoctorImportPhase;
use App\Models\TimeDoctorImport;
use App\Models\TimeDoctorImportWindow;

/**
 * Mutable state of one attempt at a phase (or at one worklog window): the running outcome counts and
 * how many records were written since the last flush. Without a window the counts are saved on the
 * import's summary, with one on the window row. Built by the import jobs and changed only by the
 * Attempt/Skip/Flush TimeDoctor record actions.
 */
class TimeDoctorImportRecording
{
    public readonly TimeDoctorImportEntity $entity;

    public int $unflushed = 0;

    /** @var array{created: int, updated: int, skipped: int, failed: int} */
    public array $counts;

    public function __construct(
        public readonly TimeDoctorImport $import,
        public readonly TimeDoctorImportPhase $phase,
        int $created = 0,
        int $updated = 0,
        public readonly ?TimeDoctorImportWindow $window = null,
    ) {
        $this->entity = $phase->entity();
        $this->counts = ['created' => $created, 'updated' => $updated, 'skipped' => 0, 'failed' => 0];
    }

    /** @param array<string, mixed> $context */
    public function addItem(TimeDoctorImportItemOutcome $outcome, string $externalId, string $reason, array $context): void
    {
        $this->import->items()->create([
            'time_doctor_import_window_id' => $this->window?->id,
            'entity'                       => $this->entity,
            'outcome'                      => $outcome,
            'external_id'                  => $externalId,
            'reason'                       => $reason,
            'context'                      => $context === [] ? null : $context,
        ]);
    }
}
