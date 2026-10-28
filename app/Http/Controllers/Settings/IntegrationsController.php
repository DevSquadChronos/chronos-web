<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Models\JiraConnection;
use App\Models\Organization;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationsController
{
    use AuthorizesRequests;

    public function index(): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('manageIntegrations', $organization);

        return Inertia::render('organization-settings/integrations', [
            'jiraConnected' => JiraConnection::query()->exists(),
        ]);
    }
}
