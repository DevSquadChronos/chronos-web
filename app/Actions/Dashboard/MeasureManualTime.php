<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;

class MeasureManualTime
{
    /** @return array{people: int, totalSeconds: int} */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $manualSeconds = collect($query->trackedTime())
            ->map(fn(array $person) => $person['manualSeconds'])
            ->filter(fn(int $seconds) => $seconds > 0);

        return [
            'people'       => $manualSeconds->count(),
            'totalSeconds' => (int) $manualSeconds->sum(),
        ];
    }
}
