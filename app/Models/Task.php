<?php

declare(strict_types = 1);

namespace App\Models;

use App\Builders\TasksBuilder;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $project_id
 * @property string $title
 * @property ?string $description
 * @property ?string $jira_issue_id
 * @property ?string $jira_issue_key
 * @property ?Carbon $created_at
 */
#[Fillable(['project_id', 'title', 'description', 'jira_issue_id', 'jira_issue_key'])]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    public function isAssigned(): bool
    {
        return $this->assignees()->exists();
    }

    /** @return BelongsToMany<User, $this> */
    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'task_user')->withTimestamps();
    }

    /** @param QueryBuilder $query */
    public function newEloquentBuilder($query): TasksBuilder
    {
        return new TasksBuilder($query);
    }

    /** @param Builder<Task> $query */
    #[Scope]
    protected function forProject(Builder $query, Project $project): void
    {
        $query->where('project_id', $project->id);
    }
}
