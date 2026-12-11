<?php

declare(strict_types = 1);

namespace App\Models;

use App\DTO\Reports\ReportQueryDTO;
use App\Enums\JiraSprintState;
use Carbon\CarbonInterface;
use Database\Factories\JiraTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $jira_project_id
 * @property string $jira_id
 * @property string $key
 * @property string $name
 * @property ?string $issue_type
 * @property bool $is_epic
 * @property ?float $estimate_points
 * @property ?Carbon $completed_at
 * @property ?string $sprint_jira_id
 * @property ?string $sprint_name
 * @property ?Carbon $sprint_started_at
 * @property ?JiraSprintState $sprint_state
 * @property ?Carbon $sprint_ended_at
 * @property ?string $epic_key
 * @property ?string $epic_name
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable(['jira_project_id', 'jira_id', 'key', 'name', 'estimate_points', 'completed_at', 'sprint_jira_id', 'sprint_name', 'sprint_started_at', 'sprint_state', 'sprint_ended_at', 'issue_type', 'is_epic', 'epic_key', 'epic_name'])]
class JiraTask extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<JiraTaskFactory> */
    use HasFactory;

    public const string EPICS_GROUP = 'epics';

    public const string BACKLOG_GROUP = 'backlog';

    /**
     * The Project page tab of a row, as SQL. It must stay equal to the rule in the `inListingGroup` scope; the
     * tab counts group by it, the rows filter by the scope, and a test pages through a tab to check they agree.
     */
    public const string GROUP_KEY_SQL = "case when jira_tasks.is_epic then 'epics' when jira_tasks.sprint_state is null then 'backlog' else jira_tasks.sprint_jira_id end";

    /** @return BelongsTo<JiraProject, $this> */
    public function jiraProject(): BelongsTo
    {
        return $this->belongsTo(JiraProject::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'estimate_points'   => 'float',
            'is_epic'           => 'boolean',
            'completed_at'      => 'datetime',
            'sprint_started_at' => 'datetime',
            'sprint_state'      => JiraSprintState::class,
            'sprint_ended_at'   => 'datetime',
        ];
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function completedBetween(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->whereBetween('jira_tasks.completed_at', [$from, $to]);
    }

    /**
     * The tasks and epics of the Jira projects linked to the project.
     *
     * @param Builder<self> $query
     */
    #[Scope]
    protected function linkedTo(Builder $query, Project $project): void
    {
        $query->whereIn('jira_tasks.jira_project_id', JiraProject::query()->where('project_id', $project->id)->select('id'));
    }

    /**
     * One tab of the Project page: the epics, the backlog (no sprint, epics aside) or the tasks of one sprint.
     * The tab counts and the rows read this same rule, so a count always equals the rows you can scroll through.
     *
     * @param Builder<self> $query
     */
    #[Scope]
    protected function inListingGroup(Builder $query, string $groupId): void
    {
        match ($groupId) {
            self::EPICS_GROUP   => $query->where('jira_tasks.is_epic', true),
            self::BACKLOG_GROUP => $query->where('jira_tasks.is_epic', false)->whereNull('jira_tasks.sprint_state'),
            default             => $query->where('jira_tasks.is_epic', false)->whereNotNull('jira_tasks.sprint_state')->where('jira_tasks.sprint_jira_id', $groupId),
        };
    }

    /**
     * The columns a Project page row reads, with the time every member tracked on the task.
     *
     * @param Builder<self> $query
     */
    #[Scope]
    protected function forProjectRows(Builder $query): void
    {
        $query
            ->select([
                'jira_tasks.id',
                'jira_tasks.key',
                'jira_tasks.name',
                'jira_tasks.epic_name',
                'jira_tasks.estimate_points',
            ])
            ->selectSub(
                self::timeEntriesOnTask(DB::query())->selectRaw('coalesce(sum(time_entries.tracked_seconds), 0)'),
                'tracked_seconds',
            );
    }

    /**
     * Jira tasks the Estimates report covers: closed in the window, in a project the query can see, and,
     * when a team or person filter is active, tracked by one of those people.
     *
     * @param Builder<self> $query
     */
    #[Scope]
    protected function estimateReport(Builder $query, ReportQueryDTO $report): void
    {
        $projectIds = $report->projectIds ?? $report->visibleProjectIds;

        $query
            ->completedBetween($report->window->from, $report->window->to)
            ->join('jira_projects', 'jira_projects.id', '=', 'jira_tasks.jira_project_id')
            ->join('projects', 'projects.id', '=', 'jira_projects.project_id')
            ->where('jira_projects.organization_id', tenant()?->getTenantKey())
            ->when($projectIds !== null, fn(Builder $builder) => $builder->whereIn('jira_projects.project_id', $projectIds ?? []))
            ->when(
                $report->roleSlugs !== null || $report->selectedPeopleIds !== [],
                fn(Builder $builder) => $builder->whereExists(fn(QueryBuilder $exists) => self::timeEntriesOnTask($exists)
                    ->whereIn('time_entries.user_id', $report->peopleIds)),
            );
    }

    /**
     * Correlated time entries on the Chronos tasks linked to the outer `jira_tasks` row.
     */
    public static function timeEntriesOnTask(QueryBuilder $query): QueryBuilder
    {
        return $query
            ->from('time_entries')
            ->join('tasks', 'tasks.id', '=', 'time_entries.task_id')
            ->whereColumn('tasks.jira_task_id', 'jira_tasks.id')
            ->whereColumn('time_entries.organization_id', 'jira_tasks.organization_id')
            ->whereNull('time_entries.deleted_at');
    }
}
