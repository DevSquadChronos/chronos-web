<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Recording;

use App\Enums\TimeDoctorRecordOutcome;
use App\Services\TimeDoctor\DTO\TimeDoctorImportRecording;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRecordRejected;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

class AttemptTimeDoctorRecord
{
    /** Partial counts are persisted this often so a killed or released attempt keeps what it wrote. */
    private const int FLUSH_EVERY = 50;

    public function __construct(
        private readonly FailTimeDoctorRecord $failRecord,
        private readonly FlushTimeDoctorRecording $flushRecording,
    ) {}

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
            $this->failRecord->handle($recording, $externalId, $exception->getMessage(), $context);

            return;
        } catch (Throwable $exception) {
            $this->failRecord->handle($recording, $externalId, $exception, $context);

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
}
