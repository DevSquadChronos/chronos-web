<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Mcp\ListMcpOAuthConnections;
use App\DTO\Mcp\McpOAuthConnectionDTO;
use App\Http\Resources\TimeDoctorImportResource;
use App\Models\JiraConnection;
use App\Models\Organization;
use App\Models\OrganizationApiKey;
use App\Models\TimeDoctorConnection;
use App\Models\User;
use App\Services\TimeDoctor\Actions\Connection\ResolvePendingTimeDoctorConnection;
use App\Support\McpToken;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Sanctum\PersonalAccessToken;

class IntegrationsController
{
    public function index(Request $request, ResolvePendingTimeDoctorConnection $resolvePending, ListMcpOAuthConnections $listMcpOAuthConnections): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user       = $request->user();
        $connection = $user->googleCalendarConnection;

        $canManageIntegrations = $user->can('manageIntegrations', $organization);

        return Inertia::render('organization-settings/integrations', [
            'jiraConnected'       => $canManageIntegrations && JiraConnection::query()->exists(),
            'googleCalendar'      => is_null($connection) ? null : ['email' => $connection->google_email],
            'externalApi'         => $canManageIntegrations ? $this->externalApi() : null,
            'timeDoctor'          => $canManageIntegrations ? $this->timeDoctor() : null,
            'timeDoctorCompanies' => $canManageIntegrations ? $resolvePending->handle($request->session(), $user)?->companyChoices() : null,
            'mcp'                 => $this->mcp($request, $user, $organization, $listMcpOAuthConnections),
        ]);
    }

    /**
     * An expired token is shown as no token: the client already gets a 401.
     * An OAuth connection is listed in the organization it works in.
     *
     * @return array{url: string, canManage: bool, token: array{createdAt: ?string, lastUsedAt: ?string, expiresAt: ?string}|null, connections: list<array{id: string, name: string, connectedAt: ?string, lastUsedAt: ?string}>}
     */
    private function mcp(Request $request, User $user, Organization $organization, ListMcpOAuthConnections $listMcpOAuthConnections): array
    {
        $token = $user->tokens()
            ->where('name', McpToken::NAME)
            ->whereJsonContains('abilities', McpToken::abilityFor($organization))
            ->latest('id')
            ->first();

        $expiresAt = $token === null ? null : $this->expiresAt($token);

        if ($expiresAt !== null && !$expiresAt->isFuture()) {
            $token = null;
        }

        return [
            'url'       => route('mcp.chronos', ['organization' => $organization->slug]),
            'canManage' => !$request->session()->has('impersonate'),
            'token'     => $token === null ? null : [
                'createdAt'  => $token->created_at?->toIso8601ZuluString('millisecond'),
                'lastUsedAt' => $token->last_used_at?->toIso8601ZuluString('millisecond'),
                'expiresAt'  => $expiresAt?->toIso8601ZuluString('millisecond'),
            ],
            'connections' => array_values($listMcpOAuthConnections->handle($user, $organization)
                ->map(fn(McpOAuthConnectionDTO $connection): array => [
                    'id'          => $connection->clientId,
                    'name'        => $connection->name,
                    'connectedAt' => $connection->connectedAt?->toIso8601ZuluString('millisecond'),
                    'lastUsedAt'  => $connection->lastUsedAt?->toIso8601ZuluString('millisecond'),
                ])
                ->all()),
        ];
    }

    /**
     * Mirrors Sanctum's guard: a token stops working at the earlier of its own
     * expires_at and created_at plus the configured lifetime.
     */
    private function expiresAt(PersonalAccessToken $token): ?CarbonInterface
    {
        $lifetime = config('sanctum.expiration');

        $limits = array_filter([
            $token->expires_at,
            is_numeric($lifetime) && (int) $lifetime !== 0 ? $token->created_at?->copy()->addMinutes((int) $lifetime) : null,
        ]);

        return $limits === [] ? null : min($limits);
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
            'latestImportStatus' => TimeDoctorImportResource::stateFor($connection)?->value,
        ];
    }
}
