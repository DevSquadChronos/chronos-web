<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\PtoRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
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
            'status'          => $this->status->value,
            'canCancel'       => $request->user()?->can('cancel', $this->resource) ?? false,
        ];
    }
}
