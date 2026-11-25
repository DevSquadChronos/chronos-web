<?php

declare(strict_types = 1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() || (bool) config('app.production_seeder')) {
            $this->call([ProductionSeeder::class]);

            return;
        }

        $this->call([
            PermissionsSeeder::class,
            UsersSeeder::class,
            MemberSeeder::class,
            ProjectSeeder::class,
            TimeEntrySeeder::class,
            PtoRequestSeeder::class,
            AppUsageSeeder::class,
            TaskTemplateSeeder::class,
            AlertSeeder::class,
            NotificationsSeeder::class,
            ActivityBaselineSeeder::class,
        ]);
    }
}
