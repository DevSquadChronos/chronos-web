<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Models\JiraConnection;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationsController
{
    public function index(Request $request): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user       = $request->user();
        $connection = $user->googleCalendarConnection;

        return Inertia::render('organization-settings/integrations', [
            'jiraConnected'  => $user->can('manageIntegrations', $organization) && JiraConnection::query()->exists(),
            'googleCalendar' => $connection === null ? null : ['email' => $connection->google_email],
        ]);
    }
}
