<?php

declare(strict_types = 1);

namespace App\Actions\Mcp;

use App\Models\Organization;
use App\Models\User;
use App\Support\McpToken;

class RevokeMcpToken
{
    public function handle(User $user, Organization $organization): void
    {
        $user->tokens()
            ->where('name', McpToken::NAME)
            ->whereJsonContains('abilities', McpToken::abilityFor($organization))
            ->delete();
    }
}
