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
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tracking_session_period_id' => TrackingSessionPeriod::factory(),
            'time_entry_id'              => TimeEntry::factory(),
            'captured_at'                => now(),
            'duration_seconds'           => 600,
            'activity_percent'           => fake()->numberBetween(0, 100),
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

    public function withActivitySplit(int $keyboard, int $mouse): static
    {
        return $this->state(fn() => [
            'keyboard_activity_percent' => $keyboard,
            'mouse_activity_percent'    => $mouse,
        ]);
    }

    public function withContentHash(string $hash): static
    {
        return $this->state(fn() => ['content_hash' => $hash]);
    }

    public function lasting(int $seconds): static
    {
        return $this->state(fn() => ['duration_seconds' => $seconds]);
    }
}
