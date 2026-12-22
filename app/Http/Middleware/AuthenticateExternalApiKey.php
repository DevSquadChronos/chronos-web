<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Models\OrganizationApiKey;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates an external system by the organization's API key and initializes tenancy for
 * that organization. The lookup runs before tenancy on purpose: the key hash is
 * unique across organizations and is the only thing that identifies the caller.
 */
class AuthenticateExternalApiKey
{
    public const string CONNECTION_ATTRIBUTE = 'organizationApiKey';

    /**
     * @param Closure(Request): (Response) $next
     *
     * @throws AuthenticationException
     * @throws \Throwable
     */
    public function handle(Request $request, Closure $next): Response
    {
        $connection = $this->connectionForKey($request->bearerToken());

        throw_if(!$connection instanceof OrganizationApiKey || !$connection->organization instanceof Organization, new AuthenticationException());

        tenancy()->initialize($connection->organization);

        $request->attributes->set(self::CONNECTION_ATTRIBUTE, $connection);

        if ($connection->last_used_at === null || $connection->last_used_at->lt(now()->subMinute())) {
            $connection->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        return $next($request);
    }

    private function connectionForKey(?string $key): ?OrganizationApiKey
    {
        if ($key === null || $key === '') {
            return null;
        }

        return OrganizationApiKey::query()
            ->withoutGlobalScopes()
            ->with('organization')
            ->where('key_hash', OrganizationApiKey::hashKey($key))
            ->first();
    }
}
