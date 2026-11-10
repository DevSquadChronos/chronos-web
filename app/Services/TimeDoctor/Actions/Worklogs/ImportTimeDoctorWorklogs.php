<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Worklogs;

use App\Enums\TimeDoctorImportWindowStatus;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Actions\Phases\DispatchesTimeDoctorWindows;
use App\Services\TimeDoctor\Jobs\ImportTimeDoctorWorklogWindowJob;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ImportTimeDoctorWorklogs implements DispatchesTimeDoctorWindows
{
    private const int WINDOW_DAYS = 7;

    private const int CHUNK = 500;

    public function __construct(private readonly RefreshTimeDoctorWorklogSummary $refreshSummary) {}

    public function dispatch(TimeDoctorImport $import): void
    {
        $this->planWindows($import);

        $import->windows()
            ->where('status', TimeDoctorImportWindowStatus::Failed)
            ->update(['status' => TimeDoctorImportWindowStatus::Pending, 'last_error' => null]);

        $this->refreshSummary->handle($import);

        /** @var Organization $organization */
        $organization = tenant();

        $import->windows()
            ->where('status', TimeDoctorImportWindowStatus::Pending)
            ->select('id')
            ->lazyById(self::CHUNK)
            ->each(fn($window) => ImportTimeDoctorWorklogWindowJob::dispatch($organization, $import->id, $window->id));
    }

    /** Existing windows are left alone, so a resume never resets finished ones. */
    private function planWindows(TimeDoctorImport $import): void
    {
        $end   = CarbonImmutable::now('UTC')->startOfDay();
        $start = $this->rangeStart($import);

        if ($start->isAfter($end)) {
            return;
        }

        $now  = now();
        $rows = [];

        $timeDoctorIds = OrganizationUser::query()
            ->where('organization_id', $import->organization_id)
            ->whereNotNull('time_doctor_id')
            ->orderBy('id')
            ->pluck('time_doctor_id');

        foreach ($timeDoctorIds as $timeDoctorId) {
            for ($startsOn = $start; !$startsOn->isAfter($end); $startsOn = $startsOn->addDays(self::WINDOW_DAYS)) {
                $rows[] = [
                    'organization_id'       => $import->organization_id,
                    'time_doctor_import_id' => $import->id,
                    'time_doctor_user_id'   => $timeDoctorId,
                    'starts_on'             => $startsOn->toDateString(),
                    'ends_on'               => min($startsOn->addDays(self::WINDOW_DAYS - 1), $end)->toDateString(),
                    'status'                => TimeDoctorImportWindowStatus::Pending->value,
                    'attempts'              => 0,
                    'created_at'            => $now,
                    'updated_at'            => $now,
                ];

                if (count($rows) >= self::CHUNK) {
                    DB::table('time_doctor_import_windows')->insertOrIgnore($rows);
                    $rows = [];
                }
            }
        }

        if ($rows !== []) {
            DB::table('time_doctor_import_windows')->insertOrIgnore($rows);
        }
    }

    private function rangeStart(TimeDoctorImport $import): CarbonImmutable
    {
        $configured = config('services.time_doctor.history_start');

        $date = $import->start_date?->toDateString()
            ?? (is_string($configured) && $configured !== '' ? $configured : null);

        return $date === null
            ? CarbonImmutable::now('UTC')->subYear()->startOfYear()
            : CarbonImmutable::parse($date, 'UTC')->startOfDay();
    }
}
