<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Enums\Can;
use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Can::cases() as $permission) {
            Permission::query()->firstOrCreate(['name' => $permission]);
        }
    }
}
