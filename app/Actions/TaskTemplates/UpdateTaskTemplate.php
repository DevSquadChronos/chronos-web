<?php

declare(strict_types = 1);

namespace App\Actions\TaskTemplates;

use App\Models\TaskTemplate;
use Illuminate\Support\Facades\DB;

class UpdateTaskTemplate
{
    /** @param array<string, mixed> $data */
    public function handle(TaskTemplate $taskTemplate, array $data): TaskTemplate
    {
        return DB::transaction(function () use ($taskTemplate, $data) {
            $taskTemplate->update([
                'name'        => $data['name'],
                'description' => $data['description'] ?? null,
            ]);

            $taskTemplate->taskTemplateTasks()->delete();

            $taskTemplate->taskTemplateTasks()->createMany(
                collect((array) $data['tasks'])->map(fn(array $task) => [
                    'title'       => $task['title'],
                    'description' => $task['description'] ?? null,
                ])->all()
            );

            return $taskTemplate;
        });
    }
}
