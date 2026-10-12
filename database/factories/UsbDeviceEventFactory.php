<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Enums\UsbDeviceAction;
use App\Models\UsbDeviceEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UsbDeviceEvent> */
class UsbDeviceEventFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $vendor = fake()->randomElement(['Kingston', 'SanDisk', 'Samsung', 'Seagate', 'WD']);

        return [
            'organization_id'   => fn() => $this->currentOrganizationId(),
            'user_id'           => User::factory(),
            'client_event_id'   => fake()->uuid(),
            'action'            => UsbDeviceAction::Connected,
            'device_identifier' => 'disk' . fake()->numberBetween(2, 9) . 's1',
            'volume_name'       => mb_strtoupper(fake()->word()),
            'volume_uuid'       => mb_strtoupper(fake()->uuid()),
            'vendor'            => $vendor,
            'model'             => $vendor . ' ' . fake()->bothify('?? ###'),
            'vendor_id'         => fake()->numberBetween(1, 65535),
            'product_id'        => fake()->numberBetween(1, 65535),
            'capacity_bytes'    => fake()->randomElement([8, 16, 32, 64, 128, 256]) * 1_000_000_000,
            'filesystem'        => fake()->randomElement(['exfat', 'msdos', 'apfs', 'hfs']),
            'occurred_at'       => now(),
        ];
    }

    public function removed(): static
    {
        return $this->state(fn() => ['action' => UsbDeviceAction::Removed]);
    }

    public function withoutDeviceDetails(): static
    {
        return $this->state(fn() => [
            'volume_name'    => null,
            'volume_uuid'    => null,
            'vendor'         => null,
            'model'          => null,
            'vendor_id'      => null,
            'product_id'     => null,
            'capacity_bytes' => null,
            'filesystem'     => null,
        ]);
    }

    public function withFileSnapshot(int $total, bool $truncated = false): static
    {
        return $this->state(fn() => [
            'file_snapshot_total'     => $total,
            'file_snapshot_truncated' => $truncated,
        ]);
    }

    public function by(User $user): static
    {
        return $this->state(fn() => ['user_id' => $user->id]);
    }
}
