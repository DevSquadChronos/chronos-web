<?php

declare(strict_types = 1);

namespace App\Actions\Mcp;

use App\Actions\Dashboard\TeamDashboardPeople;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\DTO\Dashboard\TeamDashboardQueryDTO;
use App\DTO\Dashboard\TeamPersonStatsDTO;
use App\Enums\DashboardScope;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;

class AggregateTrackedTime
{
    public const array GROUPS = ['person', 'project', 'task', 'day', 'week'];

    /** A running entry counts the seconds elapsed up to the single binding (the cut-off time). */
    public const string ELAPSED_SUM = 'SUM(CASE WHEN ended_at IS NULL THEN GREATEST(TIMESTAMPDIFF(SECOND, started_at, ?), 0) ELSE tracked_seconds END)';

    public function __construct(private readonly TeamDashboardPeople $teamDashboardPeople) {}

    /** @return array<int, array<string, mixed>> */
    public function handle(TeamDashboardQueryDTO $query, string $groupBy, bool $withIdle = false): array
    {
        return match ($groupBy) {
            'person'  => $this->byPerson($query, $withIdle),
            'project' => $this->byProject($query),
            'task'    => $this->byTask($query),
            default   => $this->byPeriod($query, $groupBy),
        };
    }

    /** @return array<int, array<string, mixed>> */
    private function byPerson(TeamDashboardQueryDTO $query, bool $withIdle): array
    {
        return $this->teamDashboardPeople->stats($query, $withIdle)
            ->sortByDesc('trackedSeconds')
            ->map(fn(TeamPersonStatsDTO $person) => [
                'personId'       => $person->userId,
                'name'           => $person->name,
                'isDeactivated'  => $person->isDeactivated,
                'isWorkingNow'   => $person->isWorkingNow,
                'trackedSeconds' => $person->trackedSeconds,
                'manualSeconds'  => $person->manualSeconds,
                'idleSeconds'    => $withIdle ? $person->idleSeconds : null,
                'meetingSeconds' => $withIdle ? $person->meetingSeconds : null,
                'daysAbsent'     => $person->daysAbsent,
            ])
            ->values()
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function byProject(TeamDashboardQueryDTO $query): array
    {
        /** @var Collection<int, object{project_id: int|string|null, seconds: int|string, people: int|string}> $totals */
        $totals = $this->entries($query)
            ->select('project_id')
            ->selectRaw(self::ELAPSED_SUM . ' as seconds', [$this->now($query)])
            ->selectRaw('COUNT(DISTINCT user_id) as people')
            ->groupBy('project_id')
            ->havingRaw('seconds > 0')
            ->orderByDesc('seconds')
            ->get();

        /** @var array<int, string> $names */
        $names = Project::query()->whereIn('id', $totals->pluck('project_id')->filter())->pluck('name', 'id')->all();

        return $totals
            ->map(fn(object $row) => [
                'projectId'      => $row->project_id === null ? null : (int) $row->project_id,
                'projectName'    => $row->project_id === null ? 'PTO' : ($names[(int) $row->project_id] ?? 'Unknown'),
                'trackedSeconds' => (int) $row->seconds,
                'peopleCount'    => (int) $row->people,
            ])
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function byTask(TeamDashboardQueryDTO $query): array
    {
        /** @var Collection<int, object{project_id: int|string|null, task_id: int|string|null, seconds: int|string}> $totals */
        $totals = $this->entries($query)
            ->select('project_id', 'task_id')
            ->selectRaw(self::ELAPSED_SUM . ' as seconds', [$this->now($query)])
            ->groupBy('project_id', 'task_id')
            ->havingRaw('seconds > 0')
            ->orderByDesc('seconds')
            ->limit(100)
            ->get();

        /** @var array<int, string> $projectNames */
        $projectNames = Project::query()->whereIn('id', $totals->pluck('project_id')->filter())->pluck('name', 'id')->all();

        $tasks = Task::query()
            ->select('id', 'title', 'jira_issue_key', 'estimate_seconds')
            ->whereIn('id', $totals->pluck('task_id')->filter())
            ->get()
            ->keyBy('id');

        return $totals
            ->map(function (object $row) use ($projectNames, $tasks, $query) {
                $task = $row->task_id === null ? null : $tasks->get((int) $row->task_id);

                return [
                    'taskId'          => $task?->id,
                    'taskTitle'       => $task?->title,
                    'jiraIssueKey'    => $task?->jira_issue_key,
                    'projectId'       => $row->project_id === null ? null : (int) $row->project_id,
                    'projectName'     => $row->project_id === null ? 'PTO' : ($projectNames[(int) $row->project_id] ?? 'Unknown'),
                    'trackedSeconds'  => (int) $row->seconds,
                    'estimateSeconds' => $query->scope === DashboardScope::Self ? null : $task?->estimate_seconds,
                ];
            })
            ->all();
    }

    /**
     * Buckets each entry by the local day it started on. Every day gets its own
     * UTC bounds, so a daylight-saving change inside the window moves nothing.
     *
     * @return array<int, array<string, mixed>>
     */
    private function byPeriod(TeamDashboardQueryDTO $query, string $groupBy): array
    {
        $days     = array_reverse($query->window->days());
        $format   = new TimeEntry()->getDateFormat();
        $bindings = [];

        foreach ($days as $day) {
            $bindings[] = DashboardWindowDTO::startOfLocalDay($day, $query->window->timezone)->format($format);
            $bindings[] = DashboardWindowDTO::startOfLocalDay(CarbonImmutable::parse($day)->addDay()->toDateString(), $query->window->timezone)->format($format);
            $bindings[] = $day;
        }

        /** @var array<string, int|string> $secondsByDay */
        $secondsByDay = $this->entries($query)
            ->selectRaw(self::ELAPSED_SUM . ' as seconds', [$this->now($query)])
            ->selectRaw('CASE' . str_repeat(' WHEN started_at >= ? AND started_at < ? THEN ?', count($days)) . ' END as day', $bindings)
            ->groupBy('day')
            ->pluck('seconds', 'day')
            ->all();

        return collect($days)
            ->groupBy(fn(string $day) => $groupBy === 'week' ? CarbonImmutable::parse($day)->startOfWeek(CarbonInterface::MONDAY)->toDateString() : $day)
            ->map(fn(Collection $days) => [
                'periodStart'    => (string) $days->first(),
                'periodEnd'      => (string) $days->last(),
                'trackedSeconds' => (int) $days->sum(fn(string $day) => (int) ($secondsByDay[$day] ?? 0)),
            ])
            ->values()
            ->all();
    }

    /**
     * Same rule as the totals (MeasureTrackedTime): a running entry counts the
     * time elapsed so far, never past the end of the window.
     */
    private function now(TeamDashboardQueryDTO $query): string
    {
        $now = CarbonImmutable::now()->lessThan($query->window->to) ? CarbonImmutable::now() : $query->window->to;

        return $now->format(new TimeEntry()->getDateFormat());
    }

    private function entries(TeamDashboardQueryDTO $query): QueryBuilder
    {
        return TimeEntry::query()
            ->forPeopleBetween($query->peopleIds, $query->window->from, $query->window->to, $query->timeProjectIds)
            ->toBase();
    }
}
