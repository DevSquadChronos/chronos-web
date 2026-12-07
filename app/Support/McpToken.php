<?php

declare(strict_types = 1);

namespace App\Support;

use App\Models\Organization;

/**
 * An MCP token is a Sanctum personal token with this name and a single ability
 * that ties it to one organization.
 */
final class McpToken
{
    public const string NAME = 'chronos-mcp';

    /** Fixed, so MCP tokens expire even where SANCTUM_TOKEN_EXPIRATION is turned off for desktop tokens. */
    public const int LIFETIME_DAYS = 30;

    public static function abilityFor(Organization $organization): string
    {
        return "mcp:organization:{$organization->id}";
    }
}
