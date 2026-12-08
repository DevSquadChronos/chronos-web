<?php

declare(strict_types = 1);

namespace App\Support;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Serializes every flow that adds live (Pending or Approved) time off for one member, so two of
 * them cannot both pass the balance check against the same remaining hours.
 */
final class PtoMemberLock
{
    private const int LOCK_SECONDS = 10;

    private const int LOCK_WAIT_SECONDS = 5;

    /**
     * @template TReturn
     *
     * @param Closure(): TReturn $callback
     *
     * @return TReturn
     *
     * @throws LockTimeoutException
     */
    public static function run(int | string $organizationId, int | string $userId, Closure $callback): mixed
    {
        return Cache::lock("pto-request:{$organizationId}:{$userId}", self::LOCK_SECONDS)
            ->block(self::LOCK_WAIT_SECONDS, $callback);
    }
}
