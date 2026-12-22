<?php

declare(strict_types = 1);

namespace App\Mcp\Tools;

use App\Actions\Dashboard\ResolveTeamDashboardQuery;
use App\Actions\Mcp\AggregateTrackedTime;
use App\Actions\Mcp\CanViewTeamTime;
use App\Builders\TasksBuilder;
use App\Builders\TimeEntriesBuilder;
use App\Enums\DashboardScope;
use App\Mcp\Tools\Concerns\ResolvesTimeQuery;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('task-effort-vs-estimate')]
#[Description('Compares tracked effort with the estimate of tasks that the selected people worked on in the period. trackedSeconds is the all-time total tracked on the task by everyone (including people who left or were deactivated, and running timers so far); for a manager (scope "projects") it only counts time on their projects. Only available to people who can see their team\'s time; people who only see their own time get an error. A task is over estimate when percentUsed is above 100. Returns at most 100 tasks, most over estimate first.')]
#[IsReadOnly]
class TaskEstimatesTool extends Tool
{
    use ResolvesTimeQuery;

    private const int LIMIT = 100;

    public function handle(Request $request, ResolveTeamDashboardQuery $resolveTeamDashboardQuery, CanViewTeamTime $canViewTeamTime): ResponseFactory
    {
        $request->validate(['only_over_estimate' => ['nullable', 'boolean']]);

        $query = $this->resolveTimeQuery($request, $resolveTeamDashboardQuery, $canViewTeamTime);

        if ($query->scope === DashboardScope::Self) {
            return Response::make(Response::error('Task estimates are only available to people who can see their team\'s time (like on Reports). You can still ask for your own tracked time per task with tracked-time-report.'));
        }

        $onlyOverEstimate = (bool) $request->get('only_over_estimate', false);

        $workedTaskIds = TimeEntry::query()
            ->forPeopleBetween($query->peopleIds, $query->window->from, $query->window->to, $query->timeProjectIds)
            ->whereNotNull('task_id')
            ->distinct()
            ->pluck('task_id');

        $tasks = Task::query()
            ->whereIn('id', $workedTaskIds)
            ->when(!is_null($query->timeProjectIds), fn(TasksBuilder $tasks) => $tasks->whereIn('project_id', $query->timeProjectIds ?? []))
            ->whereNotNull('estimate_seconds')
            ->where('estimate_seconds', '>', 0)
            ->get(['id', 'project_id', 'title', 'jira_issue_key', 'estimate_seconds']);

        /** @var array<int, int|string> $trackedByTask */
        $trackedByTask = TimeEntry::query()
            ->whereIn('task_id', $tasks->modelKeys())
            ->when($query->scope === DashboardScope::Projects, fn(TimeEntriesBuilder $entries) => $entries->whereIn('project_id', $query->timeProjectIds ?? []))
            ->toBase()
            ->groupBy('task_id')
            ->select('task_id')
            ->selectRaw(AggregateTrackedTime::ELAPSED_SUM . ' as seconds', [now()->format(new TimeEntry()->getDateFormat())])
            ->pluck('seconds', 'task_id')
            ->all();

        /** @var array<int, string> $projectNames */
        $projectNames = Project::query()->whereIn('id', $tasks->pluck('project_id'))->pluck('name', 'id')->all();

        $rows = $tasks
            ->map(function (Task $task) use ($trackedByTask, $projectNames): array {
                $tracked  = (int) ($trackedByTask[$task->id] ?? 0);
                $estimate = (int) $task->estimate_seconds;

                return [
                    'taskId'           => $task->id,
                    'taskTitle'        => $task->title,
                    'jiraIssueKey'     => $task->jira_issue_key,
                    'projectId'        => $task->project_id,
                    'projectName'      => $projectNames[$task->project_id] ?? 'Unknown',
                    'estimateSeconds'  => $estimate,
                    'trackedSeconds'   => $tracked,
                    'remainingSeconds' => $estimate - $tracked,
                    'percentUsed'      => (int) round($tracked / $estimate * 100),
                    'isOverEstimate'   => $tracked > $estimate,
                ];
            })
            ->filter(fn(array $row): bool => !$onlyOverEstimate || $row['isOverEstimate'])
            ->sortByDesc('percentUsed')
            ->take(self::LIMIT)
            ->values()
            ->all();

        return Response::structured([
            'window' => $this->windowSummary($query),
            'scope'  => $query->scope->value,
            'tasks'  => $rows,
        ]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'only_over_estimate' => $schema->boolean()->description('Only return tasks whose tracked time is above their estimate. Defaults to false.'),
            ...$this->timeQuerySchema($schema),
        ];
    }
}
