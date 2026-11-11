<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Enums\TimeDoctorImportEntity;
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
    /** @return 'running'|'finished'|'finished_with_failures'|null */
    public static function stateFor(TimeDoctorConnection $connection): ?string
    {
        $batch = $connection->importBatch();

        if (!$batch instanceof Batch) {
            return null;
        }

        if ($connection->importIsRunning()) {
            return 'running';
        }

        $summary = $connection->import_summary ?? [];

        return $batch->failedJobs > 0 || ($summary['failed']['total'] ?? 0) > 0 ? 'finished_with_failures' : 'finished';
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $batch         = $this->importBatch();
        $state         = self::stateFor($this->resource);
        $totalJobs     = $batch->totalJobs ?? 0;
        $processedJobs = $batch === null ? 0 : $batch->processedJobs() + $batch->failedJobs;
        $report        = new TimeDoctorImportReport((string) $this->import_batch_id);
        $summary       = $state === 'running' || $this->import_summary === null ? $report->snapshot() : $this->import_summary;

        return [
            'state'         => $state,
            'phase'         => $state === 'running' ? $report->currentEntity()?->value : null,
            'progress'      => $totalJobs === 0 ? 0 : (int) round($processedJobs / $totalJobs * 100),
            'processedJobs' => $processedJobs,
            'totalJobs'     => $totalJobs,
            'failedJobs'    => $batch->failedJobs ?? 0,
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
}
