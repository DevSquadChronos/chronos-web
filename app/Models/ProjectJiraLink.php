<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\JiraSyncStatus;
use Carbon\CarbonInterface;
use Database\Factories\ProjectJiraLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $project_id
 * @property int $jira_connection_id
 * @property string $jira_project_id
 * @property string $jira_project_key
 * @property string $jira_project_name
 * @property int $linked_by_user_id
 * @property ?string $jira_board_id
 * @property ?string $jira_board_name
 * @property ?float $hours_per_point
 * @property string $sync_status
 * @property ?Carbon $last_synced_at
 * @property ?array{imported: int, skipped: int} $last_sync_summary
 * @property ?string $last_sync_error
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'project_id',
    'jira_connection_id',
    'jira_project_id',
    'jira_project_key',
    'jira_project_name',
    'linked_by_user_id',
    'jira_board_id',
    'jira_board_name',
    'hours_per_point',
    'sync_status',
    'last_synced_at',
    'last_sync_summary',
    'last_sync_error',
])]
class ProjectJiraLink extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<ProjectJiraLinkFactory> */
    use HasFactory;

    private const int STALE_SYNC_AFTER_SECONDS = 600;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'last_synced_at'    => 'datetime',
            'last_sync_summary' => 'array',
            'hours_per_point'   => 'float',
        ];
    }

    public function isSyncRunning(): bool
    {
        return $this->sync_status === JiraSyncStatus::Running->value;
    }

    public function hasStaleRunningSync(): bool
    {
        if (!$this->isSyncRunning()) {
            return false;
        }

        if (!$this->updated_at instanceof CarbonInterface) {
            return true;
        }

        return $this->updated_at->lt(now()->subSeconds(self::STALE_SYNC_AFTER_SECONDS));
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<JiraConnection, $this> */
    public function jiraConnection(): BelongsTo
    {
        return $this->belongsTo(JiraConnection::class);
    }
}
