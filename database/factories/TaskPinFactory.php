<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\Task;
use App\Models\TaskPin;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TaskPin> */
class TaskPinFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => fn(array $attributes) => $this->organizationIdFrom(Task::class, $attributes['task_id'] ?? null),
            'task_id'         => fn(array $attributes) => Task::factory()->state(['organization_id' => $attributes['organization_id']]),
            'user_id'         => User::factory(),
            'pinned_on'       => today()->toDateString(),
        ];
    }

    public function onDay(string $date): static
    {
        return $this->state(fn() => ['pinned_on' => $date]);
    }
}
