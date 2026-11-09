<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\TimeboxCountMode;
use App\Enums\TimeboxLimitAction;
use App\Models\Task;
use App\Models\Timebox;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Timebox> */
class TimeboxFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id'   => fn(array $attributes) => $this->organizationIdFrom(Task::class, $attributes['task_id'] ?? null),
            'task_id'           => fn(array $attributes) => Task::factory()->state(['organization_id' => $attributes['organization_id']]),
            'user_id'           => User::factory(),
            'limit_seconds'     => fake()->randomElement([30, 60, 90, 120, 180, 240]) * 60,
            'counts'            => TimeboxCountMode::Today,
            'on_limit'          => TimeboxLimitAction::Notify,
            'warn_before_limit' => true,
            'warning_sent_on'   => null,
            'limit_sent_on'     => null,
        ];
    }

    public function allTime(): static
    {
        return $this->state(fn() => ['counts' => TimeboxCountMode::AllTime]);
    }

    public function pausesTimer(): static
    {
        return $this->state(fn() => ['on_limit' => TimeboxLimitAction::NotifyAndPause]);
    }

    public function withoutWarning(): static
    {
        return $this->state(fn() => ['warn_before_limit' => false]);
    }

    public function warningSentOn(string $date): static
    {
        return $this->state(fn() => ['warning_sent_on' => $date]);
    }

    public function limitSentOn(string $date): static
    {
        return $this->state(fn() => ['limit_sent_on' => $date]);
    }
}
