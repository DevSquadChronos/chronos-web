<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Facades;

use App\Services\TimeDoctor\Endpoints\AuthEndpoint;
use App\Services\TimeDoctor\Endpoints\ProjectsEndpoint;
use App\Services\TimeDoctor\Endpoints\TasksEndpoint;
use App\Services\TimeDoctor\Endpoints\UsersEndpoint;
use App\Services\TimeDoctor\Endpoints\WorklogsEndpoint;
use App\Services\TimeDoctor\TimeDoctor as Manager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static AuthEndpoint auth()
 * @method static UsersEndpoint users()
 * @method static ProjectsEndpoint projects()
 * @method static TasksEndpoint tasks()
 * @method static WorklogsEndpoint worklogs()
 *
 * @see Manager
 */
class TimeDoctor extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Manager::class;
    }
}
