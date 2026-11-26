<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\TargetHourMode;
use App\Models\MonthlyHourTarget;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MonthlyHourTarget>
 */
class MonthlyHourTargetFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => fn() => $this->currentOrganizationId(),
            'user_id'         => User::factory(),
            'month'           => today()->startOfMonth()->toDateString(),
            'mode'            => TargetHourMode::PerWorkday,
            'target_minutes'  => 480,
            'note'            => null,
        ];
    }

    public function monthTotal(int $hours): static
    {
        return $this->state(fn() => [
            'mode'           => TargetHourMode::MonthTotal,
            'target_minutes' => $hours * 60,
        ]);
    }

    public function perWorkday(int $minutes): static
    {
        return $this->state(fn() => [
            'mode'           => TargetHourMode::PerWorkday,
            'target_minutes' => $minutes,
        ]);
    }
}
