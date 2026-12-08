<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class ResolvePermittedDashboard
{
    /** @var array<string, string> */
    private const array DASHBOARDS = [
        'dashboard.company' => 'viewCompanyInsights',
        'dashboard.admin'   => 'viewAdminDashboard',
        'dashboard.team'    => 'viewTeamDashboard',
        'dashboard.index'   => 'viewUserDashboard',
    ];

    public function handle(Organization $organization, User $user): string
    {
        foreach (self::DASHBOARDS as $route => $ability) {
            if ($route === 'dashboard.company' && !$user->isOwnerOf($organization)) {
                continue;
            }

            if ($user->can($ability, $organization)) {
                return route($route, ['organization' => $organization->slug]);
            }
        }

        throw new AuthorizationException();
    }
}
