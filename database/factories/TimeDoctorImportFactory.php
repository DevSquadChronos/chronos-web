<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\TimeDoctorImportStatus;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TimeDoctorImport> */
class TimeDoctorImportFactory extends Factory
{
    use InheritsOrganization;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id'           => fn(array $attributes) => $this->organizationIdFrom(TimeDoctorConnection::class, $attributes['time_doctor_connection_id'] ?? null),
            'time_doctor_connection_id' => TimeDoctorConnection::factory(),
            'started_by_user_id'        => User::factory(),
            'status'                    => TimeDoctorImportStatus::Pending,
        ];
    }

    public function running(): static
    {
        return $this->state(fn() => [
            'status'     => TimeDoctorImportStatus::Running,
            'started_at' => now(),
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn() => [
            'status'      => TimeDoctorImportStatus::Completed,
            'started_at'  => now()->subMinutes(5),
            'finished_at' => now(),
        ]);
    }

    public function completedWithFailures(): static
    {
        return $this->state(fn() => [
            'status'      => TimeDoctorImportStatus::CompletedWithFailures,
            'started_at'  => now()->subMinutes(5),
            'finished_at' => now(),
        ]);
    }

    public function failed(string $message): static
    {
        return $this->state(fn() => [
            'status'      => TimeDoctorImportStatus::Failed,
            'started_at'  => now()->subMinutes(5),
            'finished_at' => now(),
            'last_error'  => $message,
        ]);
    }

    public function since(CarbonInterface $startDate): static
    {
        return $this->state(fn() => ['start_date' => $startDate->toDateString()]);
    }
}
