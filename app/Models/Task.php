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
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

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
        return DB::table('task_user')->where('task_id', $this->id)->exists();
    }

    /**
     * IDs of this task's current assignees.
     *
     * Deliberately not an Eloquent `belongsToMany` relation: `User` forces the
     * central DB connection (see `App\Models\Traits\UsesCentralConnection`),
     * while `Task` lives on the tenant connection, and `BelongsToMany`
     * resolves pivot queries through the related model's connection. A raw
     * `task_user` query on `Task`'s own connection avoids that mismatch.
     *
     * @return array<int, int>
     */
    public function assigneeIds(): array
    {
        /** @var array<int, int> $ids */
        $ids = DB::table('task_user')->where('task_id', $this->id)->pluck('user_id')->all();

        return $ids;
    }

    /**
     * Replaces this task's full assignee set with the given user ids.
     * Safe to call with an empty array to clear all assignees.
     *
     * @param array<int, int> $userIds
     */
    public function syncAssignees(array $userIds): void
    {
        DB::transaction(function () use ($userIds) {
            DB::table('task_user')->where('task_id', $this->id)->delete();

            $userIds = array_values(array_unique($userIds));

            if ($userIds === []) {
                return;
            }

            $now = now();

            DB::table('task_user')->insert(array_map(
                fn(int $userId) => [
                    'task_id'    => $this->id,
                    'user_id'    => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                $userIds,
            ));
        });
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
