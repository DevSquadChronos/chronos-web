<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Models\JiraConnection;
use App\Models\Organization;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Inertia\Inertia;
use Inertia\Response;

class JiraIntegrationController
{
    use AuthorizesRequests;

    public function show(): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('manageIntegrations', $organization);

        return Inertia::render('organization-settings/jira-integration', [
            'jiraConnected' => JiraConnection::query()->exists(),
        ]);
    }
}
