<?php

declare(strict_types = 1);

namespace App\Models;

use App\Builders\ProjectsBuilder;
use Carbon\CarbonImmutable;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Stringable;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property bool $is_calendar
 * @property ?string $description
 * @property ?CarbonImmutable $archived_at
 * @property ?Carbon $created_at
 * @property-read int|null $memberCount
 */
#[Fillable(['name', 'description', 'is_calendar'])]
class Project extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;
    public const string CALENDAR_NAME = 'Google Calendar';

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return Collection<int, string> */
    public function memberJoinDates(): Collection
    {
        /** @var Collection<int, string> $joinDates */
        $joinDates = $this->getConnection()
            ->table('project_user')
            ->where('project_id', $this->id)
            ->pluck('created_at', 'user_id');

        return $joinDates;
    }

    public function archive(): void
    {
        if ($this->isArchived()) {
            return;
        }

        $this->archived_at = now();
        $this->save();
    }

    public function restore(): void
    {
        if (!$this->isArchived()) {
            return;
        }

        $this->archived_at = null;
        $this->save();
    }

    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'is_calendar' => 'boolean'];
    }

    /**
     * @param Model|Builder<Project>|Relation<Project, Model, mixed> $query
     * @param mixed $value
     * @param string|null $field
     * @return Builder<Project>|Relation<Project, Model, mixed>
     */
    #[\Override]
    public function resolveRouteBindingQuery($query, $value, $field = null): Builder | Relation
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)->where('projects.is_calendar', false);
    }

    /** @param QueryBuilder $query */
    public function newEloquentBuilder($query): ProjectsBuilder
    {
        return new ProjectsBuilder($query);
    }

    /** @param Builder<Project> $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** @param Builder<Project> $query */
    #[Scope]
    protected function archived(Builder $query): void
    {
        $query->whereNotNull('archived_at');
    }

    /** @param Builder<Project> $query */
    #[Scope]
    protected function search(Builder $query, Stringable | string | null $search): void
    {
        $query->when(
            $search,
            fn(Builder $query, Stringable | string $search) => $query
                ->whereAny(['name', 'description'], 'like', '%' . $search . '%')
        );
    }

    /**
     * @param Builder<Project> $query
     * @param ?array<int, int> $projectIds
     */
    #[Scope]
    protected function visibleTo(Builder $query, ?array $projectIds): void
    {
        $query->when($projectIds !== null, fn(Builder $query) => $query->whereIn('id', $projectIds));
    }
}
