<?php

declare(strict_types = 1);

namespace App\Mcp\Tools\Concerns;

use App\Actions\Dashboard\ResolveTeamDashboardQuery;
use App\Actions\Mcp\CanViewTeamTime;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\DTO\Dashboard\TeamDashboardQueryDTO;
use App\Enums\DashboardPeriod;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;

trait ResolvesTimeQuery
{
    private const int MAX_RANGE_DAYS = 45;

    private const int MAX_IDS = 100;

    /** Idle and meeting time come from the activity samples, which are too slow to scan for longer windows. */
    protected const int MAX_IDLE_DAYS = 7;

    /** @return array<string, Type> */
    protected function timeQuerySchema(JsonSchema $schema): array
    {
        return [
            'period' => $schema->string()
                ->enum(array_column(DashboardPeriod::cases(), 'value'))
                ->description('Time window, in the user\'s timezone: "today", "yesterday", "7d" (last 7 days including today), "30d" (last 30 days including today), "week" (this week from Monday to today), "month" (this month from the 1st to today) or "range" (uses start and end). Defaults to "7d", or to "range" when start and end are given. Results return the window they cover, so "today" also tells you the current date.'),
            'start' => $schema->string()
                ->format('date')
                ->description('First day (YYYY-MM-DD), for a custom range. Give it together with end.'),
            'end' => $schema->string()
                ->format('date')
                ->description('Last day (YYYY-MM-DD), inclusive, for a custom range. Give it together with start. The range covers at most ' . self::MAX_RANGE_DAYS . ' days and never ends in the future.'),
            'project_ids' => $schema->array()
                ->items($schema->integer())
                ->description('Only count time on these projects (ids from list-projects, at most ' . self::MAX_IDS . ').'),
            'people_ids' => $schema->array()
                ->items($schema->integer())
                ->description('Only count time of these people (ids from list-people, at most ' . self::MAX_IDS . '). Without it, deactivated members are left out.'),
        ];
    }

    protected function resolveTimeQuery(
        Request $request,
        ResolveTeamDashboardQuery $resolveTeamDashboardQuery,
        CanViewTeamTime $canViewTeamTime,
    ): TeamDashboardQueryDTO {
        /** @var User $user */
        $user     = $request->user();
        $timezone = $user->resolvedTimezone();

        // LLM clients often send optional strings as "" or " ": treat them as left out.
        $request->merge(array_map(
            fn(mixed $value) => is_string($value) && trim($value) === '' ? null : $value,
            ['start' => $request->get('start'), 'end' => $request->get('end')],
        ));

        $validated = $request->validate([
            'period'        => ['nullable', 'string', 'in:' . implode(',', array_column(DashboardPeriod::cases(), 'value'))],
            'start'         => ['nullable', 'required_if:period,range', 'required_with:end', 'date_format:Y-m-d'],
            'end'           => ['nullable', 'required_if:period,range', 'required_with:start', 'date_format:Y-m-d', 'after_or_equal:start'],
            'project_ids'   => ['nullable', 'array', 'max:' . self::MAX_IDS],
            'project_ids.*' => ['integer', 'min:1'],
            'people_ids'    => ['nullable', 'array', 'max:' . self::MAX_IDS],
            'people_ids.*'  => ['integer', 'min:1'],
        ]);

        /** @var array<int, int> $requestedProjectIds */
        $requestedProjectIds = array_map(intval(...), $validated['project_ids'] ?? []);

        /** @var array<int, int> $requestedPeopleIds */
        $requestedPeopleIds = array_map(intval(...), $validated['people_ids'] ?? []);

        /** @var Organization $organization */
        $organization = tenant();

        $query = $resolveTeamDashboardQuery->handle(
            $organization,
            $user,
            $this->timeWindow($validated, $timezone),
            $requestedProjectIds,
            [],
            $requestedPeopleIds,
            ownTimeOnly: !$canViewTeamTime->handle($organization, $user),
        );

        if ($requestedProjectIds !== [] && $query->projectIds === null) {
            throw ValidationException::withMessages(['project_ids' => 'None of the requested projects exist or are visible to you.']);
        }

        if ($requestedPeopleIds !== [] && $query->selectedPeopleIds === []) {
            throw ValidationException::withMessages(['people_ids' => 'None of the requested people exist or are visible to you.']);
        }

        return $query;
    }

    /** @param array<string, mixed> $validated */
    private function timeWindow(array $validated, string $timezone): DashboardWindowDTO
    {
        $hasDates = filled($validated['start'] ?? null);
        $period   = DashboardPeriod::tryFrom((string) ($validated['period'] ?? '')) ?? ($hasDates ? DashboardPeriod::Range : DashboardPeriod::Past7Days);
        $today    = CarbonImmutable::now($timezone)->startOfDay();

        if ($hasDates && $period !== DashboardPeriod::Range) {
            throw ValidationException::withMessages(['period' => 'start and end only apply when period is "range" (or when period is left out).']);
        }

        [$startDate, $endDate] = match ($period) {
            DashboardPeriod::Today      => [$today->toDateString(), $today->toDateString()],
            DashboardPeriod::Yesterday  => [$today->subDay()->toDateString(), $today->subDay()->toDateString()],
            DashboardPeriod::Past7Days  => [$today->subDays(6)->toDateString(), $today->toDateString()],
            DashboardPeriod::Past30Days => [$today->subDays(29)->toDateString(), $today->toDateString()],
            DashboardPeriod::ThisWeek   => [$today->startOfWeek(CarbonImmutable::MONDAY)->toDateString(), $today->toDateString()],
            DashboardPeriod::ThisMonth  => [$today->startOfMonth()->toDateString(), $today->toDateString()],
            DashboardPeriod::Range      => [(string) $validated['start'], (string) $validated['end']],
        };

        if ($period === DashboardPeriod::Range) {
            $this->ensureRangeIsAllowed($startDate, $endDate, $today);
        }

        return DashboardWindowDTO::forDates($period, $startDate, $endDate, $timezone);
    }

    private function ensureRangeIsAllowed(string $startDate, string $endDate, CarbonImmutable $today): void
    {
        if ((int) CarbonImmutable::parse($startDate)->diffInDays(CarbonImmutable::parse($endDate)) + 1 > self::MAX_RANGE_DAYS) {
            throw ValidationException::withMessages(['end' => 'The range cannot span more than ' . self::MAX_RANGE_DAYS . ' days.']);
        }

        if ($endDate > $today->toDateString()) {
            throw ValidationException::withMessages(['end' => 'The range cannot end in the future.']);
        }
    }

    protected function ensureIdleWindowIsAllowed(TeamDashboardQueryDTO $query): void
    {
        if (count($query->window->days()) > self::MAX_IDLE_DAYS) {
            throw ValidationException::withMessages(['include_idle' => 'include_idle only works for periods of up to ' . self::MAX_IDLE_DAYS . ' days (for example "today", "yesterday", "7d" or "week"). Leave it out for longer periods.']);
        }
    }

    /** @return array{startDate: string, endDate: string, timezone: string} */
    protected function windowSummary(TeamDashboardQueryDTO $query): array
    {
        return [
            'startDate' => $query->window->startDate,
            'endDate'   => $query->window->endDate,
            'timezone'  => $query->window->timezone,
        ];
    }
}
