<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Jobs;

use App\Enums\QueuePriority;
use App\Enums\TimeDoctorImportItemOutcome;
use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Enums\TimeDoctorRecordOutcome;
use App\Models\Organization;
use App\Models\TimeDoctorImport;
use App\Models\TimeEntry;
use App\Services\TimeDoctor\Actions\Import\StartTimeDoctorImportPhase;
use App\Services\TimeDoctor\Actions\Recording\AttemptTimeDoctorRecord;
use App\Services\TimeDoctor\Actions\Recording\FlushTimeDoctorRecording;
use App\Services\TimeDoctor\Actions\Recording\StartTimeDoctorPhaseRecording;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Makes every user a member of the projects they have imported time on, then completes the import. No Time Doctor requests. */
class ImportTimeDoctorMemberships implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private const string UNEXPECTED_FAILURE_MESSAGE = 'The import failed unexpectedly. Please try again.';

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

    private const int CHUNK = 500;

    public function handle(
        StartTimeDoctorImportPhase $startPhase,
        StartTimeDoctorPhaseRecording $startRecording,
        FlushTimeDoctorRecording $flushRecording,
        AttemptTimeDoctorRecord $attemptRecord,
    ): void {
        $import = $startPhase->handle($this->importId, TimeDoctorImportPhase::Memberships);

        if ($import === null) {
            return;
        }

        $recording = $startRecording->handle($import, TimeDoctorImportPhase::Memberships);

        try {
            TimeEntry::query()
                ->whereNotNull('time_doctor_key')
                ->whereNotNull('project_id')
                ->select('user_id', 'project_id')
                ->distinct()
                ->orderBy('project_id')
                ->orderBy('user_id')
                ->toBase()
                ->chunk(self::CHUNK, function ($pairs) use ($attemptRecord, $recording): void {
                    foreach ($pairs as $pair) {
                        $attemptRecord->handle(
                            $recording,
                            "{$pair->user_id}:{$pair->project_id}",
                            fn(): TimeDoctorRecordOutcome => $this->ensureMembership((int) $pair->user_id, (int) $pair->project_id),
                            ['user_id'                    => (int) $pair->user_id, 'project_id' => (int) $pair->project_id],
                        );
                    }
                });
        } finally {
            $flushRecording->handle($recording);
        }

        $this->complete($import);
    }

    private function complete(TimeDoctorImport $import): void
    {
        $summary          = $import->summary ?? [];
        $summary['notes'] = [
            __('Imported members have the Developer role. The Admin Dashboard only counts Developer-role hours until an admin changes their roles.'),
        ];

        $import->update([
            'status'          => $import->items()->where('outcome', TimeDoctorImportItemOutcome::Failed)->exists() ? TimeDoctorImportStatus::CompletedWithFailures : TimeDoctorImportStatus::Completed,
            'current_phase'   => null,
            'completed_steps' => TimeDoctorImportPhase::total(),
            'finished_at'     => now(),
            'summary'         => $summary,
        ]);
    }

    private function ensureMembership(int $userId, int $projectId): TimeDoctorRecordOutcome
    {
        $inserted = DB::table('project_user')->insertOrIgnore([
            'organization_id' => $this->organization->id,
            'project_id'      => $projectId,
            'user_id'         => $userId,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $inserted === 1 ? TimeDoctorRecordOutcome::Created : TimeDoctorRecordOutcome::Unchanged;
    }
}
