<?php

declare(strict_types = 1);

namespace App\Models;

use App\Builders\TasksBuilder;
use App\Observers\TaskObserver;
use Carbon\CarbonImmutable;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Override;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $project_id
 * @property string $title
 * @property ?string $description
 * @property ?int $requested_by_user_id
 * @property ?int $user_id
 * @property ?string $calendar_event_id
 * @property ?string $jira_issue_id
 * @property ?string $jira_issue_key
 * @property bool $is_from_jira
 * @property ?int $jira_task_id
 * @property bool $is_ad_hoc
 * @property ?string $time_doctor_id
 * @property ?CarbonImmutable $completed_at
 * @property ?int $estimate_seconds
 * @property ?float $story_points
 * @property ?Carbon $created_at
 */
#[ObservedBy(TaskObserver::class)]
#[Fillable(['project_id', 'title', 'description', 'requested_by_user_id', 'jira_issue_id', 'jira_issue_key', 'is_ad_hoc', 'user_id', 'calendar_event_id', 'time_doctor_id'])]
class Task extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = ['is_from_jira' => false];

    /** @param QueryBuilder $query */
    public function newEloquentBuilder($query): TasksBuilder
    {
        return new TasksBuilder($query);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Every member's timebox on this task. Each is private to its member, so
     * always constrain by user_id before reading it.
     *
     * @return HasMany<Timebox, $this>
     */
    public function timeboxes(): HasMany
    {
        return $this->hasMany(Timebox::class);
    }

    public function jiraKey(): ?string
    {
        return $this->is_from_jira ? $this->jira_issue_key : null;
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return ['is_ad_hoc' => 'boolean', 'is_from_jira' => 'boolean', 'completed_at' => 'immutable_datetime', 'story_points' => 'float'];
    }

    /** @param Builder<Task> $query */
    #[Scope]
    protected function forProject(Builder $query, Project $project): void
    {
        $query->where('project_id', $project->id);
    }
}
