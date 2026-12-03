<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\ReportQueryDTO;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * One row per person who has paid time off in the period, with the number of paid time off requests, the total paid
 * time and the periods it covers, whether an approver granted it through a time off request or the integration API
 * sent it. A period is a run of consecutive days, read in the report's timezone. People with no paid time off do not
 * appear. A PTO belongs to no project, so the project filter does not apply.
 */
class BuildPaidTimeOffReport
{
    /**
     * @return array{
     *     rows: list<array{
     *         userId: int,
     *         name: string,
     *         requests: int,
     *         seconds: int,
     *         periods: list<array{from: string, to: string, requests: int, seconds: int}>
     *     }>,
     *     totals: array{seconds: int, requests: int, people: int}
     * }
     */
    public function handle(ReportQueryDTO $query): array
    {
        $entries = TimeEntry::query()
            ->forPeopleBetween($query->peopleIds, $query->window->from, $query->window->to)
            ->pto()
            ->with('user:id,name')
            ->get(['id', 'user_id', 'started_at', 'tracked_seconds']);

        $rows = $entries
            ->groupBy('user_id')
            ->map(fn(Collection $personEntries, int | string $userId): array => [
                'userId'   => (int) $userId,
                'name'     => (string) $personEntries->first()?->user?->name,
                'requests' => $personEntries->count(),
                'seconds'  => (int) $personEntries->sum('tracked_seconds'),
                'periods'  => $this->periods($personEntries, $query->window->timezone),
            ])
            ->sortBy([['name', 'asc'], ['userId', 'asc']])
            ->values();

        return [
            'rows'   => array_values($rows->all()),
            'totals' => [
                'seconds'  => (int) $rows->sum('seconds'),
                'requests' => (int) $rows->sum('requests'),
                'people'   => $rows->count(),
            ],
        ];
    }

    /**
     * @param Collection<int, TimeEntry> $entries
     * @return list<array{from: string, to: string, requests: int, seconds: int}>
     */
    private function periods(Collection $entries, string $timezone): array
    {
        $periods = [];

        $entries
            ->groupBy(fn(TimeEntry $entry): string => $entry->started_at->setTimezone($timezone)->toDateString())
            ->sortKeys()
            ->each(function (Collection $dayEntries, string $date) use (&$periods): void {
                $last     = array_key_last($periods);
                $requests = $dayEntries->count();
                $seconds  = (int) $dayEntries->sum('tracked_seconds');

                if ($last !== null && CarbonImmutable::parse($periods[$last]['to'])->addDay()->toDateString() === $date) {
                    $periods[$last]['to'] = $date;
                    $periods[$last]['requests'] += $requests;
                    $periods[$last]['seconds'] += $seconds;

                    return;
                }

                $periods[] = ['from' => $date, 'to' => $date, 'requests' => $requests, 'seconds' => $seconds];
            });

        return $periods;
    }
}
