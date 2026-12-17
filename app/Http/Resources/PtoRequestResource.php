<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\PtoRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The requester's own view of a request, so it carries the rejection reason.
 *
 * @mixin PtoRequest
 */
class PtoRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $days = $this->periodDays();

        return [
            'id'              => $this->id,
            'date'            => $days->first()->date->toDateString(),
            'endDate'         => $days->last()->date->toDateString(),
            'dayCount'        => $days->count(),
            'expectedSeconds' => $days->sum('expected_seconds'),
            'partOfDay'       => $days->count() === 1 && $this->part_of_day,
            'status'          => $this->status->value,
            'reason'          => $this->isDeclined() ? $this->decision_reason : null,
            'requestedAt'     => $this->created_at?->toIso8601String(),
            'canCancel'       => $request->user()?->can('cancel', $this->resource) ?? false,
        ];
    }
}
