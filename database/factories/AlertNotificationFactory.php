<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\AlertNotificationKind;
use App\Models\Alert;
use App\Models\AlertNotification;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AlertNotification> */
class AlertNotificationFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => fn(array $attributes) => $this->organizationIdFrom(Alert::class, $attributes['alert_id'] ?? null),
            'alert_id'        => fn(array $attributes) => Alert::factory()->state(['organization_id' => $attributes['organization_id']]),
            'user_id'         => fn(array $attributes) => User::factory(),
            'task_id'         => fn(array $attributes) => Task::factory()->state(['organization_id' => $attributes['organization_id']]),
            'kind'            => AlertNotificationKind::HoursOnTask,
            'crossing_key'    => 'mult:1',
        ];
    }

    public function hoursOnTask(int $multiple = 1): static
    {
        return $this->state(fn() => [
            'kind'         => AlertNotificationKind::HoursOnTask,
            'crossing_key' => "mult:{$multiple}",
        ]);
    }

    public function taskEstimate(int $threshold = 80): static
    {
        return $this->state(fn() => [
            'kind'         => AlertNotificationKind::TaskEstimate,
            'crossing_key' => "th:{$threshold}",
        ]);
    }

    public function idleTime(?string $day = null): static
    {
        return $this->state(fn() => [
            'kind'         => AlertNotificationKind::IdleTime,
            'task_id'      => null,
            'crossing_key' => 'day:' . ($day ?? now()->toDateString()),
        ]);
    }
}
