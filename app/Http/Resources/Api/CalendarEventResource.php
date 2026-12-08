<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api;

use App\Services\GoogleCalendar\Data\GoogleCalendarEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin GoogleCalendarEvent */
class CalendarEventResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->id,
            'name'      => $this->name,
            'starts_at' => $this->startsAt->toIso8601ZuluString('millisecond'),
            'ends_at'   => $this->endsAt->toIso8601ZuluString('millisecond'),
            'all_day'   => $this->allDay,
        ];
    }
}
