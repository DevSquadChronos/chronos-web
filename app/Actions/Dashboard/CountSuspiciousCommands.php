<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Enums\SuspiciousActivityPattern;
use App\Models\SuspiciousActivityEvent;

/**
 * Suspicious command events of the people in scope that started inside the period, whatever their review status.
 * Counts the same de-duplicated events as the suspicious activity report.
 */
class CountSuspiciousCommands
{
    /** @return array{suspiciousCommands: array{count: int}} */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        return [
            'suspiciousCommands' => [
                'count' => SuspiciousActivityEvent::query()
                    ->forPeopleBetween($query->userIds, $query->window->from, $query->window->to)
                    ->where('pattern', SuspiciousActivityPattern::SuspiciousCommand)
                    ->count(),
            ],
        ];
    }
}
