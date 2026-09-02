<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\DashboardQueryDTO;
use App\Enums\DashboardWidget;

class DashboardWidgets
{
    /** @return array<array-key, mixed> */
    public function resolve(DashboardWidget $widget, DashboardQueryDTO $query): array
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
    public function totalTracked(DashboardQueryDTO $query): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    public function dailyAverage(DashboardQueryDTO $query): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    public function activeProjects(DashboardQueryDTO $query): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    public function screenshots(DashboardQueryDTO $query): array
    {
        return [];
    }

    /** @return array<int, mixed> */
    public function hoursPerDay(DashboardQueryDTO $query): array
    {
        return [];
    }

    /** @return array<int, mixed> */
    public function timeByProject(DashboardQueryDTO $query): array
    {
        return [];
    }

    /** @return array<int, mixed> */
    public function timeByRole(DashboardQueryDTO $query): array
    {
        return [];
    }
}
