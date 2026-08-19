<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Models\Project;

class CountProjectsByStatus
{
    /**
     * @return array{active: int, archived: int}
     */
    public function handle(): array
    {
        return [
            'active'   => Project::query()->active()->count(),
            'archived' => Project::query()->archived()->count(),
        ];
    }
}
