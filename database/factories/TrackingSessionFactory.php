<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\TrackingSessionStatus;
use App\Models\Task;
use App\Models\TrackingSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<TrackingSession> */
class TrackingSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_session_id' => Str::uuid()->toString(),
            'user_id'           => 1,
            'task_id'           => Task::factory(),
            'started_at'        => now()->subHour(),
            'ended_at'          => null,
            'duration_seconds'  => 0,
            'status'            => TrackingSessionStatus::Running,
        ];
    }

    public function startedBy(User $user): static
    {
        return $this->state(fn() => ['user_id' => $user->id]);
    }

    public function paused(): static
    {
        return $this->state(fn() => ['status' => TrackingSessionStatus::Paused]);
    }

    public function stopped(): static
    {
        return $this->state(fn() => [
            'status'   => TrackingSessionStatus::Stopped,
            'ended_at' => now(),
        ]);
    }
}
