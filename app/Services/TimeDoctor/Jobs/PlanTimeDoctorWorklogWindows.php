<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Jobs;

use App\Enums\TimeDoctorImportEntity;
use App\Models\OrganizationUser;
use App\Models\TimeDoctorConnection;
use Carbon\CarbonImmutable;

/**
 * Last step: adds one worklog job per linked user and 7-day window to the batch, so the batch total (and the progress)
 * grows as the windows are planned. The range starts at the chosen date, or a year back when there is none.
 */
class PlanTimeDoctorWorklogWindows extends ImportTimeDoctorStep
{
    private const int WINDOW_DAYS = 7;

    private const int CHUNK = 500;

    public function handle(): void
    {
        $this->report()->working(TimeDoctorImportEntity::TimeEntry);

        $connection    = TimeDoctorConnection::query()->firstOrFail();
        $end           = CarbonImmutable::now('UTC')->startOfDay();
        $configured    = config('services.time_doctor.history_start');
        $date          = $connection->import_start_date?->toDateString() ?? (is_string($configured) && $configured !== '' ? $configured : null);
        $start         = $date === null ? $end->subYear()->startOfYear() : CarbonImmutable::parse($date, 'UTC')->startOfDay();
        $timeDoctorIds = OrganizationUser::query()
            ->where('organization_id', $this->organization->id)
            ->whereNotNull('time_doctor_id')
            ->orderBy('id')
            ->pluck('time_doctor_id');

        $windows = [];

        foreach ($timeDoctorIds as $timeDoctorId) {
            for ($startsOn = $start; !$startsOn->isAfter($end); $startsOn = $startsOn->addDays(self::WINDOW_DAYS)) {
                $windows[] = new ImportTimeDoctorWorklogWindow($this->organization, $timeDoctorId, $startsOn, min($startsOn->addDays(self::WINDOW_DAYS - 1), $end));
            }
        }

        foreach (array_chunk($windows, self::CHUNK) as $chunk) {
            $this->batch()?->add($chunk);
        }
    }

    protected function failedEntity(): TimeDoctorImportEntity
    {
        return TimeDoctorImportEntity::TimeEntry;
    }
}
