<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\Screenshot;
use App\Models\TimeEntry;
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
            'time_entry_id'    => TimeEntry::factory(),
            'captured_at'      => now(),
            'duration_seconds' => 600,
            'activity_percent' => fake()->numberBetween(0, 100),
        ];
    }

    /**
     * Anchor the capture to the work it documents, at a moment inside that entry's
     * window. A screenshot cannot be taken outside the session that produced it, so
     * fixtures must not place one there.
     */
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

    public function lasting(int $seconds): static
    {
        return $this->state(fn() => ['duration_seconds' => $seconds]);
    }
}
