<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Worklogs;

use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportWindowStatus;
use App\Models\Organization;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Actions\Import\AdvanceTimeDoctorImport;
use App\Services\TimeDoctor\Jobs\RunTimeDoctorImportJob;

class FinishTimeDoctorWorklogWindow
{
    public function __construct(
        private readonly RefreshTimeDoctorWorklogSummary $refreshSummary,
        private readonly AdvanceTimeDoctorImport $advanceImport,
    ) {}

    /** Refreshes the counters; the window that leaves none pending moves the import on. */
    public function handle(TimeDoctorImport $import): void
    {
        $this->refreshSummary->handle($import);

        $stillRunning = $import->current_phase === TimeDoctorImportPhase::Worklogs
            && !$import->isFinished()
            && !$import->windows()->where('status', TimeDoctorImportWindowStatus::Pending)->exists();

        if (!$stillRunning || !$this->advanceImport->handle($import, TimeDoctorImportPhase::Worklogs)) {
            return;
        }

        /** @var Organization $organization */
        $organization = tenant();

        RunTimeDoctorImportJob::dispatch($organization, $import->id);
    }
}
