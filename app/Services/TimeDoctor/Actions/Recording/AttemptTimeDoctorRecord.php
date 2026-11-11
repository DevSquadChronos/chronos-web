<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Recording;

use App\Enums\TimeDoctorImportItemOutcome;
use App\Enums\TimeDoctorRecordOutcome;
use App\Services\TimeDoctor\DTO\TimeDoctorImportRecording;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRecordRejected;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AttemptTimeDoctorRecord
{
    /** Partial counts are persisted this often so a killed or released attempt keeps what it wrote. */
    private const int FLUSH_EVERY = 50;

    public function __construct(private readonly FlushTimeDoctorRecording $flushRecording) {}

    /**
     * Writes one record atomically. A failure is recorded and swallowed so the phase carries on.
     *
     * @param Closure(): TimeDoctorRecordOutcome $write
     * @param array<string, mixed> $context
     */
    public function handle(TimeDoctorImportRecording $recording, string $externalId, Closure $write, array $context = []): void
    {
        try {
            $outcome = DB::transaction($write);
        } catch (TimeDoctorRecordRejected $exception) {
            $this->recordFailure($recording, $externalId, $exception->getMessage(), $context);

            return;
        } catch (Throwable $exception) {
            Log::warning('Time Doctor import record failed', [
                'organization_id' => $recording->import->organization_id,
                'import_id'       => $recording->import->id,
                'entity'          => $recording->entity->value,
                'external_id'     => $externalId,
                'exception'       => $exception::class,
            ]);

            $this->recordFailure($recording, $externalId, __('The record could not be saved.'), $context);

            return;
        }

        match ($outcome) {
            TimeDoctorRecordOutcome::Created => $recording->counts['created']++,
            TimeDoctorRecordOutcome::Updated => $recording->counts['updated']++,
            default                          => null,
        };

        if (++$recording->unflushed >= self::FLUSH_EVERY) {
            $this->flushRecording->handle($recording);
        }
    }

    /** @param array<string, mixed> $context */
    private function recordFailure(TimeDoctorImportRecording $recording, string $externalId, string $reason, array $context): void
    {
        $recording->counts['failed']++;

        $recording->addItem(TimeDoctorImportItemOutcome::Failed, $externalId, $reason, $context);
    }
}
