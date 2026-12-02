<?php

declare(strict_types = 1);

namespace App\Support;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * The one lock behind the "at most 1 PTO per local day" rule. Every flow that records a PTO
 * entry (web approval, integration API) must run its check and insert inside it, because
 * `time_entries` has no unique index to fall back on.
 *
 * Several days are locked one after another in ascending date order, so two flows covering
 * overlapping days can never wait on each other.
 */
final class PtoDayLock
{
    private const int LOCK_SECONDS = 10;

    private const int LOCK_WAIT_SECONDS = 5;

    /**
     * @template TReturn
     *
     * @param list<string> $localDates `Y-m-d` days in the member's timezone
     * @param Closure(): TReturn $callback
     *
     * @return TReturn
     *
     * @throws LockTimeoutException
     */
    public static function run(int | string $organizationId, int | string $userId, array $localDates, Closure $callback): mixed
    {
        $localDates = array_values(array_unique($localDates));

        sort($localDates);

        $locked = $callback;

        foreach (array_reverse($localDates) as $localDate) {
            $inner  = $locked;
            $locked = fn(): mixed => Cache::lock("pto-day:{$organizationId}:{$userId}:{$localDate}", self::LOCK_SECONDS)
                ->block(self::LOCK_WAIT_SECONDS, $inner);
        }

        return $locked();
    }
}
