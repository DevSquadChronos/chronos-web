<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Models\JiraConnection;
use App\Models\Organization;
use App\Models\OrganizationApiKey;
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

        $canManageIntegrations = $user->can('manageIntegrations', $organization);

        return Inertia::render('organization-settings/integrations', [
            'jiraConnected'  => $canManageIntegrations && JiraConnection::query()->exists(),
            'googleCalendar' => $connection === null ? null : ['email' => $connection->google_email],
            'externalApi'    => $canManageIntegrations ? $this->externalApi() : null,
        ]);
    }

    /** @return array{connectedAt: ?string, connectedBy: ?string, lastUsedAt: ?string}|null */
    private function externalApi(): ?array
    {
        $connection = OrganizationApiKey::query()->with('connectedBy:id,name')->first();

        if (!$connection instanceof OrganizationApiKey) {
            return null;
        }

        return [
            'connectedAt' => $connection->created_at?->toIso8601ZuluString('millisecond'),
            'connectedBy' => $connection->connectedBy?->name,
            'lastUsedAt'  => $connection->last_used_at?->toIso8601ZuluString('millisecond'),
        ];
    }
}
