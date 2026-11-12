<?php

declare(strict_types = 1);

namespace App\Actions\Classification;

class CalculateUnproductivePercentage
{
    public function handle(int $unproductiveSeconds, int $totalTrackedSeconds): float
    {
        if ($totalTrackedSeconds <= 0) {
            return 0.0;
        }

        return min(100.0, round($unproductiveSeconds / $totalTrackedSeconds * 100, 2));
    }
}
