<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Models\User;
use App\Support\McpToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets an MCP request through only with an active member's MCP token for the
 * organization in the route. Other organizations stay hidden behind a 404.
 */
class EnsureMcpOrganizationToken
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        abort_unless($user->isMemberOf($organization), 404);

        $token = $user->currentAccessToken();

        abort_unless(
            $token->cant('*') && $token->can(McpToken::abilityFor($organization)),
            403,
            'This token cannot access this Chronos organization through MCP.',
        );

        return $next($request);
    }
}
