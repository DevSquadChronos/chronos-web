<?php

declare(strict_types = 1);

namespace App\Actions\TimeOff;

use App\Models\Organization;
use App\Models\User;

/**
 * Finds the first calendar year in which the given time off does not fit the member's balance.
 * Null when it fits, or when the organization sets no allowance. Callers run it inside the
 * member lock so the answer holds until they save.
 */
class CheckPtoBalance
{
    public function __construct(private readonly ResolvePtoBalance $resolvePtoBalance) {}

    /**
     * @param array<string, int> $secondsByDate requested seconds keyed by local `Y-m-d` day
     *
     * @return array{year: int, available: int, requested: int}|null
     */
    public function handle(Organization $organization, User $member, array $secondsByDate): ?array
    {
        $requestedByYear = [];

        foreach ($secondsByDate as $date => $seconds) {
            $year                   = (int) substr($date, 0, 4);
            $requestedByYear[$year] = ($requestedByYear[$year] ?? 0) + $seconds;
        }

        ksort($requestedByYear);

        foreach ($requestedByYear as $year => $requested) {
            $available = $this->resolvePtoBalance->handle($organization, $member, $year);

            if ($available !== null && $requested > $available) {
                return ['year' => $year, 'available' => $available, 'requested' => $requested];
            }
        }

        return null;
    }
}
