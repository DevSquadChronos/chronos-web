<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\PtoRequestStatus;
use App\Models\PtoRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** @extends Factory<PtoRequest> */
class PtoRequestFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id'  => fn() => $this->currentOrganizationId(),
            'user_id'          => User::factory(),
            'batch_id'         => fn() => (string) Str::uuid(),
            'date'             => Carbon::today()->addDays(fake()->numberBetween(1, 30))->toDateString(),
            'expected_seconds' => 8 * 3600,
            'part_of_day'      => false,
            'status'           => PtoRequestStatus::Pending,
            'decided_by'       => null,
            'decided_at'       => null,
            'time_entry_id'    => null,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn() => [
            'status'     => PtoRequestStatus::Pending,
            'decided_by' => null,
            'decided_at' => null,
        ]);
    }

    public function partOfDay(int $hours): static
    {
        return $this->state(fn() => ['expected_seconds' => $hours * 3600, 'part_of_day' => true]);
    }

    public function approved(): static
    {
        return $this->decided(PtoRequestStatus::Approved);
    }

    public function declined(?string $reason = null): static
    {
        return $this->decided(PtoRequestStatus::Declined)->state(fn() => ['decision_reason' => $reason]);
    }

    public function cancelled(): static
    {
        return $this->state(fn() => [
            'status'     => PtoRequestStatus::Cancelled,
            'decided_by' => null,
            'decided_at' => null,
        ]);
    }

    private function decided(PtoRequestStatus $status): static
    {
        return $this->state(fn() => [
            'status'     => $status,
            'decided_by' => User::factory(),
            'decided_at' => now(),
        ]);
    }
}
