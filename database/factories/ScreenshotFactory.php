<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\TrackingSessionPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Screenshot> */
class ScreenshotFactory extends Factory
{
    use InheritsOrganization;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id'            => fn(array $attributes) => $this->organizationIdFrom(TimeEntry::class, $attributes['time_entry_id'] ?? null),
            'time_entry_id'              => fn(array $attributes) => TimeEntry::factory()->state(['organization_id' => $attributes['organization_id']]),
            'user_id'                    => fn(array $attributes) => TimeEntry::query()->withoutGlobalScopes()->whereKey($attributes['time_entry_id'])->value('user_id'),
            'tracking_session_period_id' => TrackingSessionPeriod::factory(),
            'captured_at'                => now(),
            'duration_seconds'           => 600,
            'keyboard_activity_percent'  => fake()->numberBetween(0, 100),
            'mouse_activity_percent'     => fake()->numberBetween(0, 100),
            'keystrokes'                 => fake()->numberBetween(0, 6000),
            'mouse_movements'            => fake()->numberBetween(0, 9000),
        ];
    }

    public function withClientId(string $clientId): static
    {
        return $this->state(fn() => ['client_id' => $clientId]);
    }

    public function forEntry(TimeEntry $entry): static
    {
        return $this->state(fn() => [
            'time_entry_id' => $entry->id,
            'captured_at'   => $entry->started_at->copy()->addSeconds(
                fake()->numberBetween(0, (int) $entry->started_at->diffInSeconds($entry->ended_at))
            ),
        ]);
    }

    public function deleted(): static
    {
        return $this->state(fn() => ['deleted_at' => now()]);
    }

    public function withoutCounts(): static
    {
        return $this->state(fn() => [
            'keystrokes'      => null,
            'mouse_movements' => null,
        ]);
    }

    public function lasting(int $seconds): static
    {
        return $this->state(fn() => ['duration_seconds' => $seconds]);
    }
}
