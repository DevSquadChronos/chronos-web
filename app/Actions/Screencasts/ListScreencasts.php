<?php

declare(strict_types = 1);

namespace App\Actions\Screencasts;

use App\Models\Screenshot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ListScreencasts
{
    private const int CAPTURES_PER_PAGE = 60;

    private const int LOW_ACTIVITY_THRESHOLD = 30;

    private const int UNUSUAL_ACTIVITY_DEVIATION = 35;

    /** @return LengthAwarePaginator<int, Screenshot> */
    public function handle(
        User $viewedMember,
        CarbonImmutable $rangeStart,
        CarbonImmutable $rangeEnd,
        string $filter,
        int $page,
    ): LengthAwarePaginator {
        $duplicateHashes = $this->duplicateHashesFor($viewedMember, $rangeStart, $rangeEnd);
        $rangeAverage    = $this->rangeAverageFor($viewedMember, $rangeStart, $rangeEnd);
        $query           = $this->scoped($viewedMember, $rangeStart, $rangeEnd);

        match ($filter) {
            'low_activity'     => $query->whereRaw('COALESCE(ROUND((keyboard_activity_percent + mouse_activity_percent) / 2), activity_percent) < ?', [self::LOW_ACTIVITY_THRESHOLD]),
            'unusual_activity' => $query->whereRaw('ABS(COALESCE(ROUND((keyboard_activity_percent + mouse_activity_percent) / 2), activity_percent) - ?) > ?', [$rangeAverage, self::UNUSUAL_ACTIVITY_DEVIATION]),
            'identical'        => $query->whereNotNull('content_hash')->whereIn('content_hash', $duplicateHashes),
            default            => null,
        };

        /** @var LengthAwarePaginator<int, Screenshot> $paginator */
        $paginator = $query
            ->orderByDesc('captured_at')
            ->orderBy('display_index')
            ->orderBy('id')
            ->paginate(self::CAPTURES_PER_PAGE, ['*'], 'page', $page)
            ->withQueryString();

        $paginator->getCollection()->each(function (Screenshot $screenshot) use ($duplicateHashes, $rangeAverage): void {
            $combined = $this->combinedActivity($screenshot);

            $screenshot->setAttribute('is_low_activity', $combined !== null && $combined < self::LOW_ACTIVITY_THRESHOLD);
            $screenshot->setAttribute('is_unusual_activity', $combined !== null && abs($combined - $rangeAverage) > self::UNUSUAL_ACTIVITY_DEVIATION);
            $screenshot->setAttribute('is_identical', $screenshot->content_hash !== null && in_array($screenshot->content_hash, $duplicateHashes, true));
        });

        return $paginator;
    }

    /** @return array{all: int, lowActivity: int, identical: int, unusualActivity: int} */
    public function filterCounts(User $viewedMember, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        $duplicateHashes = $this->duplicateHashesFor($viewedMember, $rangeStart, $rangeEnd);
        $rangeAverage    = $this->rangeAverageFor($viewedMember, $rangeStart, $rangeEnd);
        $counts          = $this
            ->scoped($viewedMember, $rangeStart, $rangeEnd)
            ->selectRaw('COUNT(*) as all_count')
            ->selectRaw('SUM(CASE WHEN COALESCE(ROUND((keyboard_activity_percent + mouse_activity_percent) / 2), activity_percent) < ? THEN 1 ELSE 0 END) as low_activity_count', [self::LOW_ACTIVITY_THRESHOLD])
            ->selectRaw('SUM(CASE WHEN ABS(COALESCE(ROUND((keyboard_activity_percent + mouse_activity_percent) / 2), activity_percent) - ?) > ? THEN 1 ELSE 0 END) as unusual_activity_count', [$rangeAverage, self::UNUSUAL_ACTIVITY_DEVIATION])
            ->first();

        $identicalCount = $duplicateHashes === []
            ? 0
            : $this->scoped($viewedMember, $rangeStart, $rangeEnd)->whereIn('content_hash', $duplicateHashes)->count();

        return [
            'all'             => (int) ($counts?->getAttribute('all_count') ?? 0),
            'lowActivity'     => (int) ($counts?->getAttribute('low_activity_count') ?? 0),
            'identical'       => $identicalCount,
            'unusualActivity' => (int) ($counts?->getAttribute('unusual_activity_count') ?? 0),
        ];
    }

    private function combinedActivity(Screenshot $screenshot): ?int
    {
        if ($screenshot->keyboard_activity_percent !== null && $screenshot->mouse_activity_percent !== null) {
            return (int) round(($screenshot->keyboard_activity_percent + $screenshot->mouse_activity_percent) / 2);
        }

        return $screenshot->activity_percent;
    }

    /** @return Builder<Screenshot> */
    private function scoped(User $viewedMember, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): Builder
    {
        return Screenshot::query()
            ->whereHas('timeEntry', fn($query) => $query->where('user_id', $viewedMember->id))
            ->whereBetween('captured_at', [$rangeStart, $rangeEnd]);
    }

    /** @return array<int, string> */
    private function duplicateHashesFor(User $viewedMember, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): array
    {
        /** @var array<int, string> $hashes */
        $hashes = $this
            ->scoped($viewedMember, $rangeStart, $rangeEnd)
            ->whereNotNull('content_hash')
            ->select('content_hash')
            ->groupBy('content_hash')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('content_hash')
            ->all();

        return $hashes;
    }

    private function rangeAverageFor(User $viewedMember, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): float
    {
        $average = $this
            ->scoped($viewedMember, $rangeStart, $rangeEnd)
            ->selectRaw('AVG(COALESCE(ROUND((keyboard_activity_percent + mouse_activity_percent) / 2), activity_percent)) as average')
            ->value('average');

        return $average === null ? 0.0 : (float) $average;
    }
}
