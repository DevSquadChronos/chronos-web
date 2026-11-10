<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Worklogs;

use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorImportItemOutcome;
use App\Enums\TimeDoctorImportWindowStatus;
use App\Models\OrganizationUser;
use App\Models\TimeDoctorImport;
use App\Models\TimeDoctorImportWindow;

class FailTimeDoctorWorklogWindow
{
    public function __construct(private readonly FinishTimeDoctorWorklogWindow $finishWindow) {}

    /** Marks only this window failed and lists it (user, week, reason); other windows carry on. */
    public function handle(TimeDoctorImport $import, TimeDoctorImportWindow $window, string $reason): void
    {
        $window->items()->delete();

        $userId = OrganizationUser::query()
            ->where('organization_id', $import->organization_id)
            ->where('time_doctor_id', $window->time_doctor_user_id)
            ->value('user_id');

        $import->items()->create([
            'time_doctor_import_window_id' => $window->id,
            'entity'                       => TimeDoctorImportEntity::TimeEntry,
            'outcome'                      => TimeDoctorImportItemOutcome::Failed,
            'external_id'                  => $window->time_doctor_user_id,
            'reason'                       => $reason,
            'context'                      => [
                'time_doctor_user_id' => $window->time_doctor_user_id,
                'user_id'             => is_numeric($userId) ? (int) $userId : null,
                'starts_on'           => $window->starts_on->toDateString(),
                'ends_on'             => $window->ends_on->toDateString(),
            ],
        ]);

        $window->update([
            'status'     => TimeDoctorImportWindowStatus::Failed,
            'last_error' => $reason,
            'skipped'    => 0,
            'failed'     => 1,
        ]);

        $this->finishWindow->handle($import);
    }
}
