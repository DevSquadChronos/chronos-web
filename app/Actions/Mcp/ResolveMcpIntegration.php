<?php

declare(strict_types = 1);

namespace App\Actions\Mcp;

use App\DTO\Mcp\McpOAuthConnectionDTO;
use App\Models\Organization;
use App\Models\User;
use App\Support\McpToken;
use Carbon\CarbonInterface;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * What a person sees about their MCP access in the organization.
 * An expired token is shown as no token: the client already gets a 401.
 * An OAuth connection is listed in the organization it works in.
 */
class ResolveMcpIntegration
{
    public function __construct(private readonly ListMcpOAuthConnections $listMcpOAuthConnections) {}

    /**
     * @return array{url: string, canManage: bool, token: array{createdAt: ?string, lastUsedAt: ?string, expiresAt: ?string}|null, connections: list<array{id: string, name: string, connectedAt: ?string, lastUsedAt: ?string}>}
     */
    public function handle(User $user, Organization $organization, bool $canManage): array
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
            'canManage' => $canManage,
            'token'     => $token === null ? null : [
                'createdAt'  => $token->created_at?->toIso8601ZuluString('millisecond'),
                'lastUsedAt' => $token->last_used_at?->toIso8601ZuluString('millisecond'),
                'expiresAt'  => $expiresAt?->toIso8601ZuluString('millisecond'),
            ],
            'connections' => array_values($this->listMcpOAuthConnections->handle($user, $organization)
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
}
