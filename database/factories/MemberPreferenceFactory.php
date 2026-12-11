<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\MemberPreference;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MemberPreference> */
class MemberPreferenceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
        ];
    }

    public function weeklyTeamSummaryDisabled(): static
    {
        return $this->state(['weekly_team_summary_enabled' => false]);
    }
}
