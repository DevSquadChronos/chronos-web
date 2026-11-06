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
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $project_id
 * @property string $title
 * @property ?string $description
 * @property ?int $requested_by_user_id
 * @property ?string $jira_issue_id
 * @property ?string $jira_issue_key
 * @property bool $is_ad_hoc
 * @property ?int $estimate_seconds
 * @property ?float $story_points
 * @property ?Carbon $created_at
 */
#[Fillable(['project_id', 'title', 'description', 'requested_by_user_id', 'jira_issue_id', 'jira_issue_key', 'is_ad_hoc', 'estimate_seconds', 'story_points'])]
class Task extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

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

    public function isAssigned(): bool
    {
        return DB::table('task_user')->where('task_id', $this->id)->exists();
    }

    /**
     * @return array<int, int>
     */
    public function assigneeIds(): array
    {
        /** @var array<int, int> $ids */
        $ids = DB::table('task_user')->where('task_id', $this->id)->pluck('user_id')->all();

        return $ids;
    }

    /**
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

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return ['is_ad_hoc' => 'boolean', 'story_points' => 'float'];
    }

    /** @param Builder<Task> $query */
    #[Scope]
    protected function forProject(Builder $query, Project $project): void
    {
        $query->where('project_id', $project->id);
    }
}
