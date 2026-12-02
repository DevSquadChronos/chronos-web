<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\TrackingCommandAction;
use App\Enums\TrackingCommandOutcome;
use App\Enums\TrackingCommandStatus;
use App\Models\Task;
use App\Models\TrackingCommand;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TrackingCommand> */
class TrackingCommandFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => fn(array $attributes) => $this->organizationIdFrom(Task::class, $attributes['task_id'] ?? null),
            'task_id'         => fn(array $attributes) => Task::factory()->state(['organization_id' => $attributes['organization_id']]),
            'user_id'         => User::factory(),
            'action'          => TrackingCommandAction::Start,
            'status'          => TrackingCommandStatus::Pending,
            'outcome'         => null,
            'expires_at'      => now()->addSeconds(10),
        ];
    }

    public function pause(): static
    {
        return $this->state(fn() => ['action' => TrackingCommandAction::Pause, 'task_id' => null]);
    }

    public function expired(): static
    {
        return $this->state(fn() => ['expires_at' => now()->subSecond()]);
    }

    public function claimed(): static
    {
        return $this->state(fn() => ['status' => TrackingCommandStatus::Claimed, 'claimed_at' => now()]);
    }

    public function completed(TrackingCommandOutcome $outcome = TrackingCommandOutcome::Started): static
    {
        return $this->state(fn() => [
            'status'       => TrackingCommandStatus::Completed,
            'outcome'      => $outcome,
            'claimed_at'   => now(),
            'completed_at' => now(),
        ]);
    }
}
