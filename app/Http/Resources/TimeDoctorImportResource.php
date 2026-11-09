<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\TimeDoctorImport;
use App\Services\TimeDoctor\TimeDoctorImportPhases;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TimeDoctorImport
 */
class TimeDoctorImportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $summary = $this->summary ?? [];

        return [
            'id'             => $this->id,
            'status'         => $this->status->value,
            'currentPhase'   => $this->current_phase?->value,
            'completedSteps' => $this->completed_steps,
            'totalSteps'     => $this->total_steps,
            'startDate'      => $this->start_date?->toDateString(),
            'startedAt'      => $this->started_at?->toIso8601ZuluString('millisecond'),
            'finishedAt'     => $this->finished_at?->toIso8601ZuluString('millisecond'),
            'createdAt'      => $this->created_at?->toIso8601ZuluString('millisecond'),
            'startedBy'      => $this->startedBy?->name,
            'lastError'      => $this->last_error,
            'summary'        => array_map(fn(string $phase): array => [
                'phase'   => $phase,
                'created' => $summary[$phase]['created'] ?? 0,
                'updated' => $summary[$phase]['updated'] ?? 0,
                'skipped' => $summary[$phase]['skipped'] ?? 0,
                'failed'  => $summary[$phase]['failed'] ?? 0,
            ], array_keys(TimeDoctorImportPhases::ordered())),
            'notes' => $summary['notes'] ?? [],
        ];
    }
}
