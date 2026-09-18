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
            'project_id'           => Project::factory(),
            'title'                => Str::headline(fake()->slug(3)),
            'description'          => fake()->sentence(),
            'assigned_user_id'     => null,
            'requested_by_user_id' => null,
        ];
    }

    public function withoutDescription(): static
    {
        return $this->state(fn() => ['description' => null]);
    }

    public function assignedTo(User $user): static
    {
        return $this->state(fn() => ['assigned_user_id' => $user->id]);
    }

    public function requestedBy(User $user): static
    {
        return $this->state(fn() => ['requested_by_user_id' => $user->id]);
    }
}
