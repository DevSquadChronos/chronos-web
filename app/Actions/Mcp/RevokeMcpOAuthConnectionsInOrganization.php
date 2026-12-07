<?php

declare(strict_types = 1);

namespace App\Actions\Mcp;

use App\Models\McpOAuthConnection;
use App\Models\Organization;
use App\Models\User;

/**
 * Disconnects every AI assistant a person connected to one organization, so
 * reactivating them later does not bring the assistants back without asking.
 * Connections that work in other organizations are kept.
 */
class RevokeMcpOAuthConnectionsInOrganization
{
    public function __construct(private readonly RevokeMcpOAuthConnection $revokeMcpOAuthConnection) {}

    public function handle(User $user, Organization $organization): void
    {
        McpOAuthConnection::query()
            ->whereBelongsTo($user)
            ->whereBelongsTo($organization)
            ->with('client')
            ->get()
            ->each(fn(McpOAuthConnection $connection) => $this->revokeMcpOAuthConnection->handle($user, $connection->client));
    }
}
