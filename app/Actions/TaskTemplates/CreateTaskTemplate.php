<?php

declare(strict_types = 1);

namespace App\Actions\TaskTemplates;

use App\Models\TaskTemplate;
use Illuminate\Support\Facades\DB;

class CreateTaskTemplate
{
    /** @param array<string, mixed> $data */
    public function handle(array $data): TaskTemplate
    {
        return DB::transaction(function () use ($data): TaskTemplate {
            $taskTemplate = TaskTemplate::query()->create([
                'name'        => $data['name'],
                'description' => $data['description'] ?? null,
            ]);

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
