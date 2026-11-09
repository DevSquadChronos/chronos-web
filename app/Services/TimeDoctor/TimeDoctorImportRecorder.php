<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor;

use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorImportItemOutcome;
use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorRecordOutcome;
use App\Models\TimeDoctorImport;
use App\Models\TimeDoctorImportWindow;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRecordRejected;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class TimeDoctorImportRecorder
{
    /** Partial counts are persisted this often so a killed or released attempt keeps what it wrote. */
    private const int FLUSH_EVERY = 50;

    private int $unflushed = 0;

    /** @var array{created: int, updated: int, skipped: int, failed: int} */
    private array $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];

    private function __construct(
        private readonly TimeDoctorImport $import,
        private readonly TimeDoctorImportPhase $phase,
        private readonly TimeDoctorImportEntity $entity,
        private readonly ?TimeDoctorImportWindow $window = null,
    ) {}

    /**
     * Starts an attempt of a phase. Skipped and failed records are recounted from scratch (their items
     * are dropped and re-recorded), while created and updated counts carry over from earlier attempts:
     * a record written by an earlier attempt reads as unchanged on the re-run and would otherwise vanish.
     */
    public static function begin(TimeDoctorImport $import, TimeDoctorImportPhase $phase): self
    {
        $entity = $phase->entity();

        $import->items()->where('entity', $entity->value)->whereNull('time_doctor_import_window_id')->delete();

        $recorder = new self($import, $phase, $entity);
        $previous = $import->summary[$phase->value] ?? [];

        $recorder->counts['created'] = (int) ($previous['created'] ?? 0);
        $recorder->counts['updated'] = (int) ($previous['updated'] ?? 0);

        return $recorder;
    }

    /**
     * Starts an attempt of one worklog window. Counts live on the window row and follow the same
     * carry-over rule as {@see begin()}; only this window's items are dropped and re-recorded.
     */
    public static function forWindow(TimeDoctorImport $import, TimeDoctorImportWindow $window): self
    {
        $import->items()->where('time_doctor_import_window_id', $window->id)->delete();

        $recorder = new self($import, TimeDoctorImportPhase::Worklogs, TimeDoctorImportPhase::Worklogs->entity(), $window);

        $recorder->counts['created'] = $window->created;
        $recorder->counts['updated'] = $window->updated;

        return $recorder;
    }

    /**
     * Writes one record atomically. A failure is recorded and swallowed so the phase carries on.
     *
     * @param Closure(): TimeDoctorRecordOutcome $write
     * @param array<string, mixed> $context
     */
    public function attempt(string $externalId, Closure $write, array $context = []): void
    {
        try {
            $outcome = DB::transaction($write);
        } catch (TimeDoctorRecordRejected $exception) {
            $this->failed($externalId, $exception->getMessage(), $context);

            return;
        } catch (Throwable $exception) {
            $this->failed($externalId, $exception, $context);

            return;
        }

        match ($outcome) {
            TimeDoctorRecordOutcome::Created => $this->created(),
            TimeDoctorRecordOutcome::Updated => $this->updated(),
            default                          => null,
        };

        if (++$this->unflushed >= self::FLUSH_EVERY) {
            $this->flush();
        }
    }

    public function created(): void
    {
        $this->counts['created']++;
    }

    public function updated(): void
    {
        $this->counts['updated']++;
    }

    /** @param array<string, mixed> $context */
    public function skipped(string $externalId, string $reason, array $context = []): void
    {
        $this->counts['skipped']++;
        $this->item(TimeDoctorImportItemOutcome::Skipped, $externalId, $reason, $context);
    }

    /** @param array<string, mixed> $context */
    public function failed(string $externalId, Throwable | string $reason, array $context = []): void
    {
        $this->counts['failed']++;

        if ($reason instanceof Throwable) {
            Log::warning('Time Doctor import record failed', [
                'organization_id' => $this->import->organization_id,
                'import_id'       => $this->import->id,
                'entity'          => $this->entity->value,
                'external_id'     => $externalId,
                'exception'       => $reason::class,
            ]);
        }

        $this->item(
            TimeDoctorImportItemOutcome::Failed,
            $externalId,
            $reason instanceof Throwable ? __('The record could not be saved.') : $reason,
            $context,
        );
    }

    public function flush(): void
    {
        if ($this->window instanceof TimeDoctorImportWindow) {
            $this->window->forceFill($this->counts)->save();
            $this->unflushed = 0;

            return;
        }

        $summary                      = $this->import->summary ?? [];
        $summary[$this->phase->value] = $this->counts;

        $this->import->summary = $summary;
        $this->import->save();
        $this->unflushed = 0;
    }

    /** @param array<string, mixed> $context */
    private function item(TimeDoctorImportItemOutcome $outcome, string $externalId, string $reason, array $context): void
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
