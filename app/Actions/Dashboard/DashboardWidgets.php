<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Support\DashboardQuery;
use Inertia\DeferProp;
use Inertia\Inertia;

class DashboardWidgets
{
    public const array SLOTS = [
        'totalTracked',
        'dailyAverage',
        'activeProjects',
        'screenshots',
        'hoursPerDay',
        'timeByProject',
        'timeByRole',
    ];

    /** @return array<string, DeferProp> */
    public function deferred(DashboardQuery $query): array
    {
        return [
            'totalTracked'   => Inertia::defer(fn() => $this->totalTracked($query), 'totalTracked', true),
            'dailyAverage'   => Inertia::defer(fn() => $this->dailyAverage($query), 'dailyAverage', true),
            'activeProjects' => Inertia::defer(fn() => $this->activeProjects($query), 'activeProjects', true),
            'screenshots'    => Inertia::defer(fn() => $this->screenshots($query), 'screenshots', true),
            'hoursPerDay'    => Inertia::defer(fn() => $this->hoursPerDay($query), 'hoursPerDay', true),
            'timeByProject'  => Inertia::defer(fn() => $this->timeByProject($query), 'timeByProject', true),
            'timeByRole'     => Inertia::defer(fn() => $this->timeByRole($query), 'timeByRole', true),
        ];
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
