<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Task> */
class TaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id'  => Project::factory(),
            'title'       => Str::headline(fake()->slug(3)),
            'description' => fake()->sentence(),
        ];
    }

    public function withoutDescription(): static
    {
        return $this->state(fn() => ['description' => null]);
    }

    public function assignedTo(User $user): static
    {
        return $this->afterCreating(function (Task $task) use ($user) {
            $task->getConnection()->table('task_user')->insert([
                'task_id'    => $task->id,
                'user_id'    => $user->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }
}
