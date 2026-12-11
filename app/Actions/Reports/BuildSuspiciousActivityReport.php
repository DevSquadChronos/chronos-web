<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\DTO\Reports\SuspiciousActivityPatternTotalDTO;
use App\DTO\Reports\SuspiciousActivityPersonRowDTO;
use App\DTO\Reports\SuspiciousActivityReportDTO;
use App\Enums\SuspiciousActivityPattern;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Suspicious activity events of the people in scope that started inside the period, totalled per pattern, per day
 * in the viewer's timezone and per person. Every pattern and every day is listed even without events; only people
 * with at least one event are.
 */
class BuildSuspiciousActivityReport
{
    public function handle(ReportQueryDTO $query): SuspiciousActivityReportDTO
    {
        $byPerson = $this->countsByPerson($query);
        $total    = (int) $byPerson->flatten()->sum();
        $people   = count($query->peopleIds);

        return new SuspiciousActivityReportDTO(
            totalEvents: $total,
            usersInScope: $people,
            eventsPerUser: $people === 0 ? null : round($total / $people, 1),
            patterns: array_map(
                fn(SuspiciousActivityPattern $pattern) => new SuspiciousActivityPatternTotalDTO($pattern, (int) $byPerson->sum(fn(array $counts) => $counts[$pattern->value])),
                SuspiciousActivityPattern::cases(),
            ),
            days: $this->days($query),
            people: $this->people($byPerson),
        );
    }

    /** @return Collection<int, array<string, int>> */
    private function countsByPerson(ReportQueryDTO $query): Collection
    {
        $counts = [];

        $this->eventsInScope($query)
            ->select('user_id', 'pattern')
            ->selectRaw('COUNT(*) as events')
            ->groupBy('user_id', 'pattern')
            ->get()
            ->each(function (object $row) use (&$counts): void {
                $counts[(int) $row->user_id][(string) $row->pattern] = (int) $row->events;
            });

        return collect($counts)->map(fn(array $userCounts) => $this->withEveryPattern($userCounts));
    }

    /** @return list<array{date: string, counts: array<string, int>}> */
    private function days(ReportQueryDTO $query): array
    {
        $spans  = $query->window->daySpans();
        $counts = [];

        if ($query->peopleIds !== []) {
            [$dayCase, $bindings] = DashboardWindowDTO::dayCase($spans, 'started_at', new SuspiciousActivityEvent()->getDateFormat());

            $this->eventsInScope($query)
                ->selectRaw("{$dayCase} as day", $bindings)
                ->addSelect('pattern')
                ->selectRaw('COUNT(*) as events')
                ->groupBy('day', 'pattern')
                ->get()
                ->each(function (object $row) use (&$counts): void {
                    $counts[(string) $row->day][(string) $row->pattern] = (int) $row->events;
                });
        }

        return array_map(fn(array $span) => [
            'date'   => $span['date'],
            'counts' => $this->withEveryPattern($counts[$span['date']] ?? []),
        ], $spans);
    }

    /**
     * @param Collection<int, array<string, int>> $byPerson
     * @return list<SuspiciousActivityPersonRowDTO>
     */
    private function people(Collection $byPerson): array
    {
        $names = User::query()->whereKey($byPerson->keys())->pluck('name', 'id');

        return array_values($byPerson
            ->map(fn(array $counts, int $userId) => new SuspiciousActivityPersonRowDTO(
                userId: $userId,
                name: (string) ($names[$userId] ?? ''),
                total: array_sum($counts),
                counts: $counts,
            ))
            ->sortBy([['total', 'desc'], ['name', 'asc']])
            ->all());
    }

    private function eventsInScope(ReportQueryDTO $query): Builder
    {
        return SuspiciousActivityEvent::query()
            ->forPeopleBetween($query->peopleIds, $query->window->from, $query->window->to)
            ->toBase();
    }

    /**
     * @param array<string, int> $counts
     * @return array<string, int>
     */
    private function withEveryPattern(array $counts): array
    {
        $complete = [];

        foreach (SuspiciousActivityPattern::cases() as $pattern) {
            $complete[$pattern->value] = $counts[$pattern->value] ?? 0;
        }

        return $complete;
    }
}
