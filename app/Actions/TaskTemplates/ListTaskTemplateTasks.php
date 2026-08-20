<?php

declare(strict_types = 1);

namespace App\Actions\TaskTemplates;

use App\Http\Resources\TaskTemplateTaskResource;
use App\Models\TaskTemplate;
use App\Models\TaskTemplateTask;
use Illuminate\Support\Collection;

class ListTaskTemplateTasks
{
    /** @return Collection<int, array<string, mixed>> */
    public function handle(TaskTemplate $taskTemplate): Collection
    {
        return $taskTemplate->taskTemplateTasks()
            ->orderBy('id')
            ->get()
            ->map(fn(TaskTemplateTask $task) => TaskTemplateTaskResource::forTask($task));
    }
}
