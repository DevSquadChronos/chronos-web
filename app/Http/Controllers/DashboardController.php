<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Project;
use App\Models\Task;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    public function __invoke(): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $user    = Auth::user();
        $isOwner = $user->organizationRole($organization)?->slug === DefaultOrganizationRoles::OWNER;

        return Inertia::render('dashboard', [
            'getStarted' => $isOwner ? [
                'projectCreated' => Project::query()->exists(),
                'taskAdded'      => Task::query()->exists(),
                'teamInvited'    => $organization->users()->count() > 1
                    || OrganizationInvitation::query()->where('organization_id', $organization->id)->exists(),
            ] : null,
        ]);
    }
}
