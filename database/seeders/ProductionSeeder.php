<?php

declare(strict_types = 1);

namespace Database\Seeders;

use Database\Seeders\Production\OrganizationsSeeder;
use Database\Seeders\Production\UsersSeeder;
use Illuminate\Database\Seeder;

class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PermissionsSeeder::class,
            UsersSeeder::class,
            OrganizationsSeeder::class,
        ]);
    }
}
