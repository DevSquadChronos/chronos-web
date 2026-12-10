<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\JiraProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $jira_connection_id
 * @property ?int $project_id
 * @property string $jira_id
 * @property string $key
 * @property string $name
 * @property bool $is_new
 * @property ?float $hours_per_point
 * @property ?Carbon $last_synced_at
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable(['jira_connection_id', 'project_id', 'jira_id', 'key', 'name', 'is_new', 'hours_per_point', 'last_synced_at'])]
class JiraProject extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<JiraProjectFactory> */
    use HasFactory;

    /** @return BelongsTo<JiraConnection, $this> */
    public function jiraConnection(): BelongsTo
    {
        return $this->belongsTo(JiraConnection::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<JiraTask, $this> */
    public function jiraTasks(): HasMany
    {
        return $this->hasMany(JiraTask::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_new' => 'boolean', 'hours_per_point' => 'float', 'last_synced_at' => 'datetime'];
    }
}
