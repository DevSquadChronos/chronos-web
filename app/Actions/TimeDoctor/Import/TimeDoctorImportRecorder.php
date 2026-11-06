<?php

declare(strict_types = 1);

namespace App\Actions\TimeDoctor\Import;

use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorImportItemOutcome;
use App\Enums\TimeDoctorImportPhase;
use App\Models\TimeDoctorImport;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class TimeDoctorImportRecorder
{
    /** @var array{created: int, updated: int, skipped: int, failed: int} */
    private array $counts = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0];

    private function __construct(
        private readonly TimeDoctorImport $import,
        private readonly TimeDoctorImportPhase $phase,
        private readonly TimeDoctorImportEntity $entity,
    ) {}

    /** Starts a phase from scratch: its previous items are dropped so a re-run never double-counts. */
    public static function begin(TimeDoctorImport $import, TimeDoctorImportPhase $phase): self
    {
        $entity = match ($phase) {
            TimeDoctorImportPhase::Users       => TimeDoctorImportEntity::User,
            TimeDoctorImportPhase::Projects    => TimeDoctorImportEntity::Project,
            TimeDoctorImportPhase::Tasks       => TimeDoctorImportEntity::Task,
            TimeDoctorImportPhase::Worklogs    => TimeDoctorImportEntity::TimeEntry,
            TimeDoctorImportPhase::Memberships => TimeDoctorImportEntity::ProjectMember,
        };

        $import->items()->where('entity', $entity->value)->delete();

        return new self($import, $phase, $entity);
    }

    /**
     * Writes one record atomically. A failure is recorded and swallowed so the phase carries on.
     *
     * @param Closure(): RecordOutcome $write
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
            RecordOutcome::Created => $this->created(),
            RecordOutcome::Updated => $this->updated(),
            default                => null,
        };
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
        $summary                      = $this->import->summary ?? [];
        $summary[$this->phase->value] = $this->counts;

        $this->import->summary = $summary;
        $this->import->save();
    }

    /** @param array<string, mixed> $context */
    private function item(TimeDoctorImportItemOutcome $outcome, string $externalId, string $reason, array $context): void
    {
        $this->import->items()->create([
            'entity'      => $this->entity,
            'outcome'     => $outcome,
            'external_id' => $externalId,
            'reason'      => $reason,
            'context'     => $context === [] ? null : $context,
        ]);
    }
}
