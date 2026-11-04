<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\JiraTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $jira_project_id
 * @property string $jira_id
 * @property string $key
 * @property string $name
 * @property ?float $estimate_points
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable(['jira_project_id', 'jira_id', 'key', 'name', 'estimate_points'])]
class JiraTask extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<JiraTaskFactory> */
    use HasFactory;

    /** @return BelongsTo<JiraProject, $this> */
    public function jiraProject(): BelongsTo
    {
        return $this->belongsTo(JiraProject::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['estimate_points' => 'float'];
    }
}
