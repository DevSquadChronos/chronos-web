<?php

declare(strict_types = 1);

namespace App\Models;

use App\Builders\TaskTemplatesBuilder;
use Database\Factories\TaskTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Stringable;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property ?string $description
 * @property ?Carbon $created_at
 * @property-read int|null $taskCount
 */
#[Fillable(['name', 'description'])]
class TaskTemplate extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<TaskTemplateFactory> */
    use HasFactory;

    /** @return HasMany<TaskTemplateTask, $this> */
    public function taskTemplateTasks(): HasMany
    {
        return $this->hasMany(TaskTemplateTask::class);
    }

    /** @param QueryBuilder $query */
    public function newEloquentBuilder($query): TaskTemplatesBuilder
    {
        return new TaskTemplatesBuilder($query);
    }

    /** @param Builder<TaskTemplate> $query */
    #[Scope]
    protected function search(Builder $query, Stringable | string | null $search): void
    {
        $query->when(
            $search,
            fn(Builder $query, Stringable | string $search) => $query
                ->whereAny(['name', 'description'], 'like', '%' . $search . '%')
        );
    }
}
