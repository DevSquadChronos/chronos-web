<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Jobs;

use App\Enums\QueuePriority;
use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Enums\TimeDoctorImportWindowStatus;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\Actions\Import\StartTimeDoctorImportPhase;
use App\Services\TimeDoctor\Actions\Worklogs\RefreshTimeDoctorWorklogSummary;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Plans one window per Time Doctor user and week, then runs them as a batch placed in front of the rest of
 * the chain, so the import only moves on once every window has finished. Failed windows do not stop it.
 */
class ImportTimeDoctorWorklogs implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private const string UNEXPECTED_FAILURE_MESSAGE = 'The import failed unexpectedly. Please try again.';

    private const int WINDOW_DAYS = 7;

    private const int CHUNK = 500;

    public function __construct(
        private readonly Organization $organization,
        private readonly int $importId,
    ) {
        $this->onQueue(QueuePriority::LongTimeout->value);
    }

    public function failed(?Throwable $exception): void
    {
        $this->organization->run(function () use ($exception): void {
            $import = TimeDoctorImport::query()->find($this->importId);

            if (!$import instanceof TimeDoctorImport || $import->isFinished()) {
                return;
            }

            $import->update([
                'status'      => TimeDoctorImportStatus::Failed,
                'last_error'  => $exception instanceof TimeDoctorException ? $exception->getMessage() : self::UNEXPECTED_FAILURE_MESSAGE,
                'finished_at' => now(),
            ]);
        });
    }

    public function handle(StartTimeDoctorImportPhase $startPhase, RefreshTimeDoctorWorklogSummary $refreshSummary): void
    {
        $import = $startPhase->handle($this->importId, TimeDoctorImportPhase::Worklogs);

        if ($import === null) {
            return;
        }

        $this->planWindows($import);

        $import->windows()
            ->where('status', TimeDoctorImportWindowStatus::Failed)
            ->update(['status' => TimeDoctorImportWindowStatus::Pending, 'last_error' => null]);

        $refreshSummary->handle($import);

        $windowIds = $import->windows()->where('status', TimeDoctorImportWindowStatus::Pending)->pluck('id');

        if ($windowIds->isEmpty()) {
            return;
        }

        $windowJobs = $windowIds->map(fn($windowId): ImportTimeDoctorWorklogWindow => new ImportTimeDoctorWorklogWindow($this->organization, $import->id, (int) $windowId));

        $this->prependToChain(
            Bus::batch($windowJobs->all())
                ->name('Time Doctor worklogs')
                ->allowFailures()
                ->onQueue($this->queue),
        );
    }

    /** Existing windows are left alone, so a resume never resets finished ones. */
    private function planWindows(TimeDoctorImport $import): void
    {
        $end   = CarbonImmutable::now('UTC')->startOfDay();
        $start = $this->rangeStart($import);

        if ($start->isAfter($end)) {
            return;
        }

        $now           = now();
        $rows          = [];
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
        $date       = $import->start_date?->toDateString()
            ?? (is_string($configured) && $configured !== '' ? $configured : null);

        return $date === null
            ? CarbonImmutable::now('UTC')->subYear()->startOfYear()
            : CarbonImmutable::parse($date, 'UTC')->startOfDay();
    }
}
