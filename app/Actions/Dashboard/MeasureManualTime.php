<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;

class MeasureManualTime
{
    /** @return array{people: int, totalSeconds: int} */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $manualSeconds = array_filter(
            array_map(fn(array $person) => $person['manualSeconds'], $query->trackedTime()),
            fn(int $seconds) => $seconds > 0,
        );

        return [
            'people'       => count($manualSeconds),
            'totalSeconds' => array_sum($manualSeconds),
        ];
    }
}
