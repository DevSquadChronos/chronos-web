<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\TaskTemplate;
use App\Models\TaskTemplateTask;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<TaskTemplateTask> */
class TaskTemplateTaskFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'task_template_id' => TaskTemplate::factory(),
            'title'            => Str::headline(fake()->slug(3)),
            'description'      => fake()->sentence(),
        ];
    }

    public function withoutDescription(): static
    {
        return $this->state(fn() => ['description' => null]);
    }
}
