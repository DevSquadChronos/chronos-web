<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Enums\DashboardWidget;
use App\Support\DashboardQuery;

class DashboardWidgets
{
    /** @return array<array-key, mixed> */
    public function resolve(DashboardWidget $widget, DashboardQuery $query): array
    {
        return match ($widget) {
            DashboardWidget::TotalTracked   => $this->totalTracked($query),
            DashboardWidget::DailyAverage   => $this->dailyAverage($query),
            DashboardWidget::ActiveProjects => $this->activeProjects($query),
            DashboardWidget::Screenshots    => $this->screenshots($query),
            DashboardWidget::HoursPerDay    => $this->hoursPerDay($query),
            DashboardWidget::TimeByProject  => $this->timeByProject($query),
            DashboardWidget::TimeByRole     => $this->timeByRole($query),
        };
    }

    /** @return array<string, mixed> */
    public function totalTracked(DashboardQuery $query): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    public function dailyAverage(DashboardQuery $query): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    public function activeProjects(DashboardQuery $query): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    public function screenshots(DashboardQuery $query): array
    {
        return [];
    }

    /** @return array<int, mixed> */
    public function hoursPerDay(DashboardQuery $query): array
    {
        return [];
    }

    /** @return array<int, mixed> */
    public function timeByProject(DashboardQuery $query): array
    {
        return [];
    }

    /** @return array<int, mixed> */
    public function timeByRole(DashboardQuery $query): array
    {
        return [];
    }
}
