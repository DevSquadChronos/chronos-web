<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Phases;

use App\Enums\TimeDoctorRecordOutcome;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Models\TimeEntry;
use App\Services\TimeDoctor\Actions\Recording\AttemptTimeDoctorRecord;
use App\Services\TimeDoctor\DTO\TimeDoctorImportRecording;
use Illuminate\Support\Facades\DB;

/** Makes every user a member of the projects they have imported time on. No Time Doctor requests. */
class ImportTimeDoctorMemberships implements ImportsTimeDoctorPhase
{
    private const int CHUNK = 500;

    public function __construct(private readonly AttemptTimeDoctorRecord $attemptRecord) {}

    public function handle(TimeDoctorImport $import, TimeDoctorConnection $connection, string $token, TimeDoctorImportRecording $recording): void
    {
        TimeEntry::query()
            ->whereNotNull('time_doctor_key')
            ->whereNotNull('project_id')
            ->select('user_id', 'project_id')
            ->distinct()
            ->orderBy('project_id')
            ->orderBy('user_id')
            ->toBase()
            ->chunk(self::CHUNK, function ($pairs) use ($import, $recording): void {
                foreach ($pairs as $pair) {
                    $this->attemptRecord->handle(
                        $recording,
                        "{$pair->user_id}:{$pair->project_id}",
                        fn(): TimeDoctorRecordOutcome => $this->ensure($import, (int) $pair->user_id, (int) $pair->project_id),
                        ['user_id'                    => (int) $pair->user_id, 'project_id' => (int) $pair->project_id],
                    );
                }
            });
    }

    private function ensure(TimeDoctorImport $import, int $userId, int $projectId): TimeDoctorRecordOutcome
    {
        $inserted = DB::table('project_user')->insertOrIgnore([
            'organization_id' => $import->organization_id,
            'project_id'      => $projectId,
            'user_id'         => $userId,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return $inserted === 1 ? TimeDoctorRecordOutcome::Created : TimeDoctorRecordOutcome::Unchanged;
    }
}
