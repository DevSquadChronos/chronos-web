<?php

declare(strict_types = 1);

namespace App\Http\Resources\Reports;

use App\DTO\Reports\TodayRowDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read TodayRowDTO $resource
 */
class TodayRowResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = $this->resource;

        return [
            'userId'        => $row->userId,
            'name'          => $row->name,
            'avatar'        => $row->avatar,
            'timezone'      => $row->timezone,
            'date'          => $row->date,
            'status'        => $row->status->value,
            'pausedSince'   => $row->pausedSince?->toIso8601ZuluString('millisecond'),
            'workedSeconds' => $row->workedSeconds,
            'startedAt'     => $row->startedAt?->toIso8601ZuluString('millisecond'),
            'expectedEndAt' => $row->expectedEndAt?->toIso8601ZuluString('millisecond'),
            'leftSeconds'   => $row->leftSeconds,
            'bands'         => array_map(fn(array $band): array => [
                'startedAt'          => $band['startedAt']->toIso8601ZuluString('millisecond'),
                'endedAt'            => $band['endedAt']->toIso8601ZuluString('millisecond'),
                'label'              => $band['label'],
                'isPto'              => $band['isPto'],
                'isManuallyAdjusted' => $band['isManuallyAdjusted'],
            ], $row->bands),
        ];
    }
}
