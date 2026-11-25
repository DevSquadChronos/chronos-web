<?php

declare(strict_types = 1);

namespace App\Actions\Mcp;

use App\DTO\Mcp\McpOAuthConnectionDTO;
use App\Models\McpOAuthConnection;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Laravel\Passport\Client;
use Stancl\Tenancy\Database\TenantScope;

/**
 * The AI assistants a person connected with OAuth that work in the
 * organization: the ones that reached it, the ones that have not reached any
 * organization yet, and the ones tied to an organization the person is no
 * longer an active member of, so they can still be disconnected. A connection stays alive while its access token or
 * its refresh token still works. Each assistant registers its own client
 * right before the person connects it, so the client's creation is the
 * connection date. The assistant gets a new access token each time it
 * refreshes, so the newest one tells when it was last active.
 */
class ListMcpOAuthConnections
{
    /** @return Collection<int, McpOAuthConnectionDTO> */
    public function handle(User $user, Organization $organization): Collection
    {
        $ownTokens = fn(Builder $query): Builder => $query->where('user_id', $user->id);

        return Client::query()
            ->where('revoked', false)
            ->whereNotIn('id', McpOAuthConnection::query()
                ->withoutGlobalScope(TenantScope::class)
                ->whereBelongsTo($user)
                ->whereNot('organization_id', $organization->id)
                ->whereIn('organization_id', $user->organizations()->wherePivotNull('deactivated_at')->select('organizations.id'))
                ->select('client_id'))
            ->whereHas('tokens', fn(Builder $query): Builder => $ownTokens($query)
                ->where('revoked', false)
                ->where(fn(Builder $query): Builder => $query
                    ->where('expires_at', '>', now())
                    ->orWhereHas('refreshToken', fn(Builder $query): Builder => $query
                        ->where('revoked', false)
                        ->where('expires_at', '>', now()))))
            ->withMax(['tokens as last_used_at' => $ownTokens], 'created_at')
            ->orderBy('name')
            ->get()
            ->map(fn(Client $client): McpOAuthConnectionDTO => new McpOAuthConnectionDTO(
                clientId: (string) $client->getKey(),
                name: $client->name,
                connectedAt: $client->created_at?->toImmutable(),
                lastUsedAt: $this->date($client->getAttribute('last_used_at')),
            ));
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        return is_string($value) ? CarbonImmutable::parse($value) : null;
    }
}
