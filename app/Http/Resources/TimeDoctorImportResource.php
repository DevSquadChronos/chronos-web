<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Enums\TimeDoctorImportPhase;
use App\Models\TimeDoctorImport;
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
            'summary'        => array_map(fn(TimeDoctorImportPhase $case): array => [
                'phase'   => $case->value,
                'created' => $summary[$case->value]['created'] ?? 0,
                'updated' => $summary[$case->value]['updated'] ?? 0,
                'skipped' => $summary[$case->value]['skipped'] ?? 0,
                'failed'  => $summary[$case->value]['failed'] ?? 0,
            ], TimeDoctorImportPhase::cases()),
            'notes' => $summary['notes'] ?? [],
        ];
    }
}
