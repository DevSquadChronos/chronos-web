<?php

declare(strict_types = 1);

namespace App\Mcp\Tools;

use App\Actions\Dashboard\MeasureTrackedTime;
use App\Actions\Dashboard\ResolveTeamDashboardQuery;
use App\Actions\Mcp\AggregateTrackedTime;
use App\Actions\Mcp\CanViewTeamTime;
use App\DTO\Dashboard\TeamDashboardQueryDTO;
use App\Mcp\Tools\Concerns\ResolvesTimeQuery;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tracked-time-report')]
#[Description('Tracked time for a period, grouped by person, project, task, day or week. Use it for questions like "who tracked the most hours last week", "how much time went into project X this month" or "how did our hours trend day by day". Only counts time the signed-in user is allowed to see. Durations are in seconds. totals.peopleCount is the number of people in scope, not the number who tracked time. Deactivated members and people who are no longer members are left out unless people_ids names them. idleSeconds and meetingSeconds are null unless include_idle is true with group_by "person" (periods of up to 7 days). Totals match the dashboards: they include paid time off (PTO), which also counts as manual time.')]
#[IsReadOnly]
class TrackedTimeReportTool extends Tool
{
    use ResolvesTimeQuery;

    public function handle(
        Request $request,
        ResolveTeamDashboardQuery $resolveTeamDashboardQuery,
        CanViewTeamTime $canViewTeamTime,
        MeasureTrackedTime $measureTrackedTime,
        AggregateTrackedTime $aggregateTrackedTime,
    ): ResponseFactory {
        // LLM clients often send optional strings as "": treat it as left out.
        if (trim((string) $request->get('group_by')) === '') {
            $request->merge(['group_by' => null]);
        }

        $request->validate([
            'group_by'     => ['nullable', 'string', 'in:' . implode(',', AggregateTrackedTime::GROUPS)],
            'include_idle' => ['nullable', 'boolean'],
        ]);

        $query       = $this->resolveTimeQuery($request, $resolveTeamDashboardQuery, $canViewTeamTime);
        $groupBy     = (string) ($request->get('group_by') ?? 'person');
        $includeIdle = $groupBy === 'person' && (bool) $request->get('include_idle', false);

        if ($includeIdle) {
            $this->ensureIdleWindowIsAllowed($query);
        }

        $rows = $aggregateTrackedTime->handle($query, $groupBy, $includeIdle);

        return Response::structured([
            'window'  => $this->windowSummary($query),
            'scope'   => $query->scope->value,
            'groupBy' => $groupBy,
            'totals'  => $groupBy === 'person'
                ? $this->personTotals($query, $rows, $includeIdle)
                : $this->totalsWithoutIdle($query, $measureTrackedTime),
            'rows' => $rows,
        ]);
    }

    /**
     * Sums the person rows, so the people are only measured once.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array{trackedSeconds: int, manualSeconds: int, idleSeconds: ?int, meetingSeconds: ?int, peopleCount: int}
     */
    private function personTotals(TeamDashboardQueryDTO $query, array $rows, bool $includeIdle): array
    {
        $rows = collect($rows);

        return [
            'trackedSeconds' => (int) $rows->sum('trackedSeconds'),
            'manualSeconds'  => (int) $rows->sum('manualSeconds'),
            'idleSeconds'    => $includeIdle ? (int) $rows->sum('idleSeconds') : null,
            'meetingSeconds' => $includeIdle ? (int) $rows->sum('meetingSeconds') : null,
            'peopleCount'    => count($query->peopleIds),
        ];
    }

    /**
     * @return array{trackedSeconds: int, manualSeconds: int, idleSeconds: ?int, meetingSeconds: ?int, peopleCount: int}
     */
    private function totalsWithoutIdle(TeamDashboardQueryDTO $query, MeasureTrackedTime $measureTrackedTime): array
    {
        $measured = collect($measureTrackedTime->perPerson($query->peopleIds, $query->window, $query->timeProjectIds, withActivity: false));

        return [
            'trackedSeconds' => (int) $measured->sum('trackedSeconds'),
            'manualSeconds'  => (int) $measured->sum('manualSeconds'),
            'idleSeconds'    => null,
            'meetingSeconds' => null,
            'peopleCount'    => count($query->peopleIds),
        ];
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'group_by' => $schema->string()
                ->enum(AggregateTrackedTime::GROUPS)
                ->description('How to break the time down. "person" also returns manual time, absent workdays and, with include_idle, idle and meeting time. "task" returns at most 100 rows. Defaults to "person".'),
            'include_idle' => $schema->boolean()
                ->description('Only with group_by "person", for periods of up to 7 days: also measure idle time (tracked time without keyboard or mouse activity, outside meeting apps) and meeting time (tracked time while a meeting app was in use). Slower on large teams. Defaults to false.'),
            ...$this->timeQuerySchema($schema),
        ];
    }
}
