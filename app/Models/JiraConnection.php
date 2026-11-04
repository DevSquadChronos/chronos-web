<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\JiraConnectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $connected_by_user_id
 * @property string $site_url
 * @property string $email
 * @property string $api_token
 * @property ?string $story_points_field_id
 * @property ?Carbon $created_at
 */
#[Fillable(['connected_by_user_id', 'site_url', 'email', 'api_token', 'story_points_field_id'])]
#[Hidden(['api_token'])]
class JiraConnection extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<JiraConnectionFactory> */
    use HasFactory;

    /** @return HasMany<ProjectJiraLink, $this> */
    public function projectJiraLinks(): HasMany
    {
        return $this->hasMany(ProjectJiraLink::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['api_token' => 'encrypted'];
    }
}
