<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\UsbDeviceEvent;
use App\Models\UsbVolumeFile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UsbVolumeFile> */
class UsbVolumeFileFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'usb_device_event_id' => UsbDeviceEvent::factory(),
            'parent_path'         => fake()->randomElement(['/', '/Documents', '/Photos/2026', '/Projects/' . fake()->word()]),
            'name'                => fake()->word() . '-' . fake()->numberBetween(1, 999_999) . '.' . fake()->fileExtension(),
            'is_directory'        => false,
            'size_bytes'          => fake()->numberBetween(1_000, 50_000_000),
            'path_hash'           => fn(array $attributes) => UsbVolumeFile::pathHash($attributes['parent_path'], $attributes['name']),
        ];
    }

    public function directory(): static
    {
        return $this->state(fn() => [
            'name'         => fake()->word() . '-' . fake()->numberBetween(1, 999_999),
            'is_directory' => true,
            'size_bytes'   => null,
        ]);
    }
}
