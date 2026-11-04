<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Models\JiraConnection;
use App\Models\Organization;
use App\Models\OrganizationApiKey;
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
            'externalApi'   => $this->externalApi(),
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
