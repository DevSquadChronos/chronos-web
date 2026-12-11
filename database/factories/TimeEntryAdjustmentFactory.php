<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\TimeEntryAdjustmentAction;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TimeEntryAdjustment> */
class TimeEntryAdjustmentFactory extends Factory
{
    use InheritsOrganization;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => fn(array $attributes) => $this->organizationIdFrom(TimeEntry::class, $attributes['time_entry_id'] ?? null),
            'time_entry_id'   => fn(array $attributes) => TimeEntry::factory()->state(['organization_id' => $attributes['organization_id']]),
            'user_id'         => fake()->numberBetween(1, 100),
            'action'          => TimeEntryAdjustmentAction::Updated,
            'reason'          => fake()->sentence(),
            'changes'         => null,
        ];
    }

    public function forUser(int $userId): static
    {
        return $this->state(fn() => ['user_id' => $userId]);
    }

    public function created(): static
    {
        return $this->state(fn() => ['action' => TimeEntryAdjustmentAction::Created]);
    }

    public function updated(): static
    {
        return $this->state(fn() => ['action' => TimeEntryAdjustmentAction::Updated]);
    }

    public function deleted(): static
    {
        return $this->state(fn() => ['action' => TimeEntryAdjustmentAction::Deleted]);
    }
}
