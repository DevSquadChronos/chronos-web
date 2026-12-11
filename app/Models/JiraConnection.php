<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\JiraSyncStatus;
use Carbon\CarbonInterface;
use Database\Factories\JiraConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $connected_by_user_id
 * @property string $site
 * @property string $cloud_id
 * @property string $access_token
 * @property string $refresh_token
 * @property Carbon $token_expires_at
 * @property JiraSyncStatus $sync_status
 * @property ?Carbon $last_synced_at
 * @property ?string $last_sync_error
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'connected_by_user_id',
    'site',
    'cloud_id',
    'access_token',
    'refresh_token',
    'token_expires_at',
    'sync_status',
    'last_synced_at',
    'last_sync_error',
])]
#[Hidden(['access_token', 'refresh_token'])]
class JiraConnection extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<JiraConnectionFactory> */
    use HasFactory;

    public const int STALE_SYNC_AFTER_SECONDS = 600;

    /** @return BelongsTo<User, $this> */
    public function connectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by_user_id');
    }

    /** @return HasMany<JiraProject, $this> */
    public function jiraProjects(): HasMany
    {
        return $this->hasMany(JiraProject::class);
    }

    public function isSyncRunning(): bool
    {
        return $this->sync_status === JiraSyncStatus::Running;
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

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'access_token'     => 'encrypted',
            'refresh_token'    => 'encrypted',
            'token_expires_at' => 'datetime',
            'last_synced_at'   => 'datetime',
            'sync_status'      => JiraSyncStatus::class,
        ];
    }
}
