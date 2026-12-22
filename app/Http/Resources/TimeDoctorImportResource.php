<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorImportState;
use App\Models\TimeDoctorConnection;
use App\Services\TimeDoctor\Actions\Import\TimeDoctorImportReport;
use Illuminate\Bus\Batch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The import as the page sees it: progress from the job batch, counts and lists from the report
 * (live while the batch runs, saved on the connection once it ended).
 *
 * @mixin TimeDoctorConnection
 */
class TimeDoctorImportResource extends JsonResource
{
    /**
     * Running while the batch has jobs left; once over, the saved summary decides, so the state survives the batch
     * row being pruned.
     */
    public static function stateFor(TimeDoctorConnection $connection): ?TimeDoctorImportState
    {
        $batch   = $connection->importBatch();
        $summary = $connection->import_summary;

        if (!$batch instanceof Batch && is_null($summary)) {
            return null;
        }

        if ($connection->importIsRunning()) {
            return TimeDoctorImportState::Running;
        }

        $failedJobs    = $batch->failedJobs ?? $summary['failedJobs'] ?? 0;
        $failedRecords = $summary['failed']['total'] ?? 0;

        return $failedJobs > 0 || $failedRecords > 0
            ? TimeDoctorImportState::FinishedWithFailures
            : TimeDoctorImportState::Finished;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $batch         = $this->importBatch();
        $state         = self::stateFor($this->resource);
        $totalJobs     = $batch->totalJobs ?? 0;
        $processedJobs = is_null($batch) ? 0 : $batch->processedJobs() + $batch->failedJobs;
        $report        = new TimeDoctorImportReport((string) $this->import_batch_id);
        $summary       = $state === TimeDoctorImportState::Running || is_null($this->import_summary)
            ? $report->snapshot()
            : $this->import_summary;

        return [
            'state'         => $state?->value,
            'phase'         => $state === TimeDoctorImportState::Running ? $report->currentEntity()?->value : null,
            'progress'      => $this->progressPercent($state, $processedJobs, $totalJobs),
            'processedJobs' => $processedJobs,
            'totalJobs'     => $totalJobs,
            'failedJobs'    => $batch->failedJobs ?? $summary['failedJobs'] ?? 0,
            'startDate'     => $this->import_start_date?->toDateString(),
            'startedBy'     => $this->importStartedBy?->name,
            'startedAt'     => $batch?->createdAt->toIso8601ZuluString('millisecond'),
            'finishedAt'    => $summary['finishedAt'] ?? null,
            'summary'       => array_map(fn(TimeDoctorImportEntity $entity): array => [
                'entity'  => $entity->value,
                'created' => $summary['counts'][$entity->value]['created'] ?? 0,
                'updated' => $summary['counts'][$entity->value]['updated'] ?? 0,
                'skipped' => $summary['counts'][$entity->value]['skipped'] ?? 0,
                'failed'  => $summary['counts'][$entity->value]['failed'] ?? 0,
            ], TimeDoctorImportEntity::cases()),
            'skipped' => $summary['skipped'] ?? ['items' => [], 'total' => 0],
            'failed'  => $summary['failed'] ?? ['items' => [], 'total' => 0],
            'notes'   => $summary['notes'] ?? [],
        ];
    }

    /**
     * A finished import always reads 100%, a running one the share of its jobs already done.
     */
    private function progressPercent(?TimeDoctorImportState $state, int $processedJobs, int $totalJobs): int
    {
        if ($state !== TimeDoctorImportState::Running) {
            return 100;
        }

        return $totalJobs === 0 ? 0 : (int) round($processedJobs / $totalJobs * 100);
    }
}
