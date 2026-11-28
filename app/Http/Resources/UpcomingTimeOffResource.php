<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\TimeEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TimeEntry */
class UpcomingTimeOffResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'      => $this->id,
            'date'    => $this->started_at->setTimezone($this->user->resolvedTimezone())->toDateString(),
            'seconds' => $this->ended_at === null ? 0 : (int) $this->started_at->diffInSeconds($this->ended_at),
            'person'  => ['id' => $this->user_id, 'name' => $this->user->name],
        ];
    }
}
