<?php

declare(strict_types = 1);

namespace App\Http\Resources\Reports;

use App\DTO\Reports\ActivityBaseline\BaselineRowDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read BaselineRowDTO $resource
 */
class BaselineRowResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = $this->resource;

        return [
            'userId'             => $row->userId,
            'name'               => $row->name,
            'avatar'             => $row->avatar,
            'timezone'           => $row->timezone,
            'activity'           => $row->activity,
            'usual'              => $row->usual->usual,
            'low'                => $row->usual->low(),
            'high'               => $row->usual->high(),
            'vsUsual'            => $row->vsUsual(),
            'canViewScreencasts' => $row->canViewScreencasts,
            'flaggedPeriods'     => array_map(get_object_vars(...), $row->flaggedPeriods),
            'days'               => array_map(get_object_vars(...), $row->days),
        ];
    }
}
