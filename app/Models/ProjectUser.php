<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\ProjectUserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;
use Override;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * A member's assignment to a project. Bulk writes (insertOrIgnore) bypass the
 * tenancy creating hook, so they must always carry organization_id explicitly.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $project_id
 * @property int $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['project_id', 'user_id'])]
class ProjectUser extends Pivot
{
    use BelongsToTenant;
    /** @use HasFactory<ProjectUserFactory> */
    use HasFactory;

    #[Override]
    public $incrementing = true;

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
