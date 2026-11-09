<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\TimeDoctorImportWindowStatus;
use App\Models\TimeDoctorImport;
use App\Models\TimeDoctorImportWindow;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TimeDoctorImportWindow> */
class TimeDoctorImportWindowFactory extends Factory
{
    use InheritsOrganization;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsOn = now()->subWeeks(fake()->numberBetween(1, 100))->startOfWeek();

        return [
            'organization_id'       => fn(array $attributes) => $this->organizationIdFrom(TimeDoctorImport::class, $attributes['time_doctor_import_id'] ?? null),
            'time_doctor_import_id' => TimeDoctorImport::factory(),
            'time_doctor_user_id'   => fake()->bothify('??##??##??##'),
            'starts_on'             => $startsOn->toDateString(),
            'ends_on'               => $startsOn->addDays(6)->toDateString(),
            'status'                => TimeDoctorImportWindowStatus::Pending,
            'attempts'              => 0,
            'created'               => 0,
            'updated'               => 0,
            'skipped'               => 0,
            'failed'                => 0,
        ];
    }

    public function done(): static
    {
        return $this->state(fn() => [
            'status'   => TimeDoctorImportWindowStatus::Done,
            'attempts' => 1,
        ]);
    }

    public function failed(string $message): static
    {
        return $this->state(fn() => [
            'status'     => TimeDoctorImportWindowStatus::Failed,
            'attempts'   => 1,
            'last_error' => $message,
        ]);
    }
}
