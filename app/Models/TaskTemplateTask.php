<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\TaskTemplateTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToPrimaryModel;

/**
 * @property int $id
 * @property int $task_template_id
 * @property string $title
 * @property ?string $description
 */
#[Fillable(['task_template_id', 'title', 'description'])]
class TaskTemplateTask extends Model
{
    use BelongsToPrimaryModel;
    /** @use HasFactory<TaskTemplateTaskFactory> */
    use HasFactory;

    /** @return BelongsTo<TaskTemplate, $this> */
    public function taskTemplate(): BelongsTo
    {
        return $this->belongsTo(TaskTemplate::class);
    }

    public function getRelationshipToPrimaryModel(): string
    {
        return 'taskTemplate';
    }
}
