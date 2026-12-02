<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DailyGoalResource extends JsonResource
{
    /** @return array<string, int|string> */
    public function toArray(Request $request): array
    {
        /** @var array{date: string, timezone: string, goalSecondsNumerator: int, goalSecondsDenominator: int, displayMinutes: int} $goal */
        $goal = $this->resource;

        return [
            'date'                   => $goal['date'],
            'timezone'               => $goal['timezone'],
            'goalSecondsNumerator'   => $goal['goalSecondsNumerator'],
            'goalSecondsDenominator' => $goal['goalSecondsDenominator'],
            'displayMinutes'         => $goal['displayMinutes'],
        ];
    }
}
