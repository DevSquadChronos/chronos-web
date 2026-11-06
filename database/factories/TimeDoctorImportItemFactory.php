<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorImportItemOutcome;
use App\Models\TimeDoctorImport;
use App\Models\TimeDoctorImportItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TimeDoctorImportItem> */
class TimeDoctorImportItemFactory extends Factory
{
    use InheritsOrganization;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id'       => fn(array $attributes) => $this->organizationIdFrom(TimeDoctorImport::class, $attributes['time_doctor_import_id'] ?? null),
            'time_doctor_import_id' => TimeDoctorImport::factory(),
            'entity'                => TimeDoctorImportEntity::TimeEntry,
            'outcome'               => TimeDoctorImportItemOutcome::Skipped,
            'external_id'           => fake()->bothify('??##??##??##'),
            'reason'                => fake()->sentence(),
        ];
    }

    public function failed(): static
    {
        return $this->state(fn() => ['outcome' => TimeDoctorImportItemOutcome::Failed]);
    }
}
