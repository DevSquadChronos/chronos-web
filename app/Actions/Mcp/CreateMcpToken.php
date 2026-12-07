<?php

declare(strict_types = 1);

namespace App\Actions\Mcp;

use App\Models\Organization;
use App\Models\User;
use App\Support\McpToken;
use Laravel\Sanctum\NewAccessToken;

class CreateMcpToken
{
    public function __construct(private readonly RevokeMcpToken $revokeMcpToken) {}

    public function handle(User $user, Organization $organization): NewAccessToken
    {
        $this->revokeMcpToken->handle($user, $organization);

        return $user->createToken(McpToken::NAME, [McpToken::abilityFor($organization)], now()->addDays(McpToken::LIFETIME_DAYS));
    }
}
