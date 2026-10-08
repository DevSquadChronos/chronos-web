<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Enums\Can;
use App\Models\MonitoringSetting;
use App\Models\User;
use Illuminate\Database\Seeder;

class UsersSeeder extends Seeder
{
    public function run(): void
    {
        $devs = User::factory()->can([Can::AccessAdmin, Can::Impersonate])->withOrganization('DevSquad')->create([
            'name'  => 'DevSquad Devs',
            'email' => 'dev@devsquad.com',
        ]);

        $devs->currentOrganization?->run(
            fn() => MonitoringSetting::factory()->create(['members_can_delete_screenshots' => true]),
        );

        User::factory()->can([Can::AccessAdmin, Can::Impersonate])->create([
            'name'  => 'Another Admin User',
            'email' => 'another-admin@devsquad.com',
        ]);

        User::factory()->count(20)->create();
    }
}
