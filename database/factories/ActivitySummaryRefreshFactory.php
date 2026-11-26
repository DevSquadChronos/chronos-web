<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\ActivitySummaryRefresh;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/** @extends Factory<ActivitySummaryRefresh> */
class ActivitySummaryRefreshFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $startsAt = Carbon::today()->subDays(fake()->numberBetween(1, 30))->setTime(9, 0);

        return [
            'organization_id' => fn() => $this->currentOrganizationId(),
            'user_id'         => User::factory(),
            'starts_at'       => $startsAt,
            'ends_at'         => $startsAt->copy()->addHour(),
        ];
    }
}
