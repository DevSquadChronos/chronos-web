<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor;

use App\Services\TimeDoctor\Endpoints\AuthEndpoint;
use App\Services\TimeDoctor\Endpoints\ProjectsEndpoint;
use App\Services\TimeDoctor\Endpoints\TasksEndpoint;
use App\Services\TimeDoctor\Endpoints\UsersEndpoint;
use App\Services\TimeDoctor\Endpoints\WorklogsEndpoint;

/**
 * Entry point to the Time Doctor API. Each method returns one endpoint group; use it through
 * the `App\Services\TimeDoctor\Facades\TimeDoctor` facade or by injecting this class.
 */
class TimeDoctor
{
    public function auth(): AuthEndpoint
    {
        return resolve(AuthEndpoint::class);
    }

    public function users(): UsersEndpoint
    {
        return resolve(UsersEndpoint::class);
    }

    public function projects(): ProjectsEndpoint
    {
        return resolve(ProjectsEndpoint::class);
    }

    public function tasks(): TasksEndpoint
    {
        return resolve(TasksEndpoint::class);
    }

    public function worklogs(): WorklogsEndpoint
    {
        return resolve(WorklogsEndpoint::class);
    }
}
