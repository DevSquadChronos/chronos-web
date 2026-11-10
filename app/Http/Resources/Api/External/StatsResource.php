<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api\External;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read array{userId: int, trackedSeconds: int, idleSeconds: int} $resource
 */
class StatsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $totalMinutes = intdiv($this->resource['trackedSeconds'], 60);
        $idleMinutes  = intdiv($this->resource['idleSeconds'], 60);

        return [
            'user_id'         => $this->resource['userId'],
            'total_mins'      => $totalMinutes,
            'idle_mins'       => $idleMinutes,
            'idle_mins_ratio' => $totalMinutes === 0 ? 0 : round($idleMinutes / $totalMinutes, 4),
        ];
    }
}
