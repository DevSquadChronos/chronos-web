<?php

declare(strict_types = 1);

namespace App\Http\Requests\Concerns;

use App\Models\Project;

trait ResolvesRouteProject
{
    protected function project(): Project
    {
        /** @var Project */
        return $this->route('project');
    }
}
