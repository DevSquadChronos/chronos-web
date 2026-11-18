<?php

declare(strict_types = 1);

namespace App\Http\Resources\Reports;

use App\DTO\Reports\MeetingTimeRowDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MeetingTimeRowDTO
 */
class MeetingTimeRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'userId'         => $this->userId,
            'name'           => $this->name,
            'avatar'         => $this->avatar,
            'meetingSeconds' => $this->meetingSeconds,
            'trackedSeconds' => $this->trackedSeconds,
            'sharePercent'   => $this->sharePercent,
        ];
    }
}
