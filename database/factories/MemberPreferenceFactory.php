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
            'user_id'                               => User::factory(),
            'track_reminder_enabled'                => MemberPreference::DEFAULT_TRACK_REMINDER_ENABLED,
            'track_reminder_first_reminder_minutes' => MemberPreference::DEFAULT_TRACK_REMINDER_FIRST_REMINDER_MINUTES,
        ];
    }
}
