<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Mcp\ResolveMcpIntegration;
use App\Http\Resources\TimeDoctorImportResource;
use App\Models\JiraConnection;
use App\Models\Organization;
use App\Models\OrganizationApiKey;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Connection\ResolvePendingTimeDoctorConnection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationsController
{
    public function index(Request $request, ResolvePendingTimeDoctorConnection $resolvePending, ResolveMcpIntegration $resolveMcpIntegration): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user       = $request->user();
        $connection = $user->googleCalendarConnection;

        $canManageIntegrations = $user->can('manageIntegrations', $organization);
        $mcp                   = $resolveMcpIntegration->handle($user, $organization, false);

        return Inertia::render('organization-settings/integrations', [
            'jiraConnected'       => $canManageIntegrations && JiraConnection::query()->exists(),
            'googleCalendar'      => $connection === null ? null : ['email' => $connection->google_email],
            'externalApi'         => $canManageIntegrations ? $this->externalApi() : null,
            'timeDoctor'          => $canManageIntegrations ? $this->timeDoctor() : null,
            'timeDoctorCompanies' => $canManageIntegrations ? $resolvePending->handle($request->session(), $user)?->companyChoices() : null,
            'mcpConnected'        => $mcp['token'] !== null || $mcp['connections'] !== [],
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

    /** @return array{companyName: string, connectedAt: ?string, connectedBy: ?string, credentialsStored: bool, latestImportStatus: ?string}|null */
    private function timeDoctor(): ?array
    {
        $connection = TimeDoctorConnection::query()->with('connectedBy:id,name')->first();

        if (!$connection instanceof TimeDoctorConnection) {
            return null;
        }

        return [
            'companyName'        => $connection->company_name,
            'connectedAt'        => $connection->created_at?->toIso8601ZuluString('millisecond'),
            'connectedBy'        => $connection->connectedBy?->name,
            'credentialsStored'  => $connection->credentialsAreStored(),
            'latestImportStatus' => TimeDoctorImportResource::stateFor($connection),
        ];
    }
}
