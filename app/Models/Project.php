<?php

declare(strict_types = 1);

namespace App\Models;

use App\Builders\ProjectsBuilder;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Stringable;
use Override;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property bool $is_calendar
 * @property ?string $description
 * @property ?CarbonImmutable $archived_at
 * @property ?string $time_doctor_id
 * @property ?Carbon $created_at
 * @property-read int|null $memberCount
 * @property-read EloquentCollection<int, User> $managers
 * @property-read int|null $taskCount
 * @property-read int|null $doneTaskCount
 */
#[Fillable(['name', 'description', 'is_calendar', 'time_doctor_id'])]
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

    /** @return BelongsToMany<User, $this, ProjectUser, 'pivot'> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(ProjectUser::class)
            ->withTimestamps();
    }

    /** @return BelongsToMany<User, $this, ProjectUser, 'pivot'> */
    public function managers(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->using(ProjectUser::class)
            ->whereExists(fn(QueryBuilder $query) => $query
                ->selectRaw('1')
                ->from('organization_user')
                ->join('roles', 'roles.id', '=', 'organization_user.role_id')
                ->whereColumn('organization_user.user_id', 'users.id')
                ->whereColumn('organization_user.organization_id', 'project_user.organization_id')
                ->whereNull('organization_user.deactivated_at')
                ->where('roles.slug', DefaultOrganizationRoles::MANAGER))
            ->orderByPivot('created_at')
            ->orderByPivot('id');
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return HasMany<JiraProject, $this> */
    public function jiraProjects(): HasMany
    {
        return $this->hasMany(JiraProject::class);
    }

    /**
     * Raw timestamps keyed by user id; toBase() skips the pivot's date cast so values stay strings.
     *
     * @return Collection<int, string>
     */
    public function memberJoinDates(): Collection
    {
        return ProjectUser::query()
            ->where('project_id', $this->id)
            ->toBase()
            ->pluck('created_at', 'user_id');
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
    #[Override]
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
