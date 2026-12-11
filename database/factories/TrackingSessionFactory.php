<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\TrackingSessionStatus;
use App\Models\Task;
use App\Models\TrackingSession;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<TrackingSession> */
class TrackingSessionFactory extends Factory
{
    use InheritsOrganization;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'client_session_id' => Str::uuid()->toString(),
            'user_id'           => 1,
            'organization_id'   => fn(array $attributes) => $this->organizationIdFrom(Task::class, $attributes['task_id'] ?? null),
            'task_id'           => fn(array $attributes) => Task::factory()->state(['organization_id' => $attributes['organization_id']]),
            'started_at'        => now()->subHour(),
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

    public function syncedAt(CarbonInterface $at): static
    {
        return $this->state(fn() => ['updated_at' => $at]);
    }
}
