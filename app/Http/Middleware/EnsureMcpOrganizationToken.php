<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use App\Models\McpOAuthConnection;
use App\Models\Organization;
use App\Models\User;
use App\Support\McpToken;
use Closure;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\AccessToken;
use Laravel\Sanctum\PersonalAccessToken;
use Stancl\Tenancy\Database\TenantScope;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets an MCP request through only for an active member of the organization in
 * the route, with either their MCP token for that organization or an OAuth
 * token from an AI assistant they connected to it. Other organizations stay
 * hidden behind a 404.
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

        abort_unless(
            $this->tokenCanAccess($user, $organization),
            403,
            'This token cannot access this Chronos organization through MCP.',
        );

        return $next($request);
    }

    /**
     * An OAuth connection is approved outside any organization, so it has to
     * respect the organization's two-factor requirement here, as the MCP
     * token does when it is created. The first organization it reaches is the
     * only one it works in.
     */
    private function tokenCanAccess(User $user, Organization $organization): bool
    {
        /** @var AccessToken<mixed>|PersonalAccessToken $token */
        $token = $user->currentAccessToken();

        if ($token instanceof AccessToken) {
            return $token->can(Registrar::OAUTH_SCOPE)
                && (!$organization->requiresTwoFactor() || $user->hasEnabledTwoFactorAuthentication())
                && $this->connectionWorksIn($user, $token, $organization);
        }

        return $token->cant('*') && $token->can(McpToken::abilityFor($organization));
    }

    /** @param  AccessToken<mixed>  $token */
    private function connectionWorksIn(User $user, AccessToken $token, Organization $organization): bool
    {
        $connection = McpOAuthConnection::query()
            ->withoutGlobalScope(TenantScope::class)
            ->firstOrCreate(['user_id' => $user->id, 'client_id' => $token->oauth_client_id]);

        return $connection->organization()->is($organization);
    }
}
