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

    public function deleted(): static
    {
        return $this->state(fn() => ['deleted_at' => now()]);
    }

    public function lasting(int $seconds): static
    {
        return $this->state(fn() => ['duration_seconds' => $seconds]);
    }
}
