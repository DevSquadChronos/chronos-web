<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Project;
use App\Models\Task;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    public function __invoke(): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        return Inertia::render('dashboard', [
            'getStarted' => [
                'projectCreated' => Project::query()->exists(),
                'taskAdded'      => Task::query()->exists(),
                'teamInvited'    => $organization->users()->count() > 1
                    || OrganizationInvitation::query()->where('organization_id', $organization->id)->exists(),
            ],
        ]);
    }
}
