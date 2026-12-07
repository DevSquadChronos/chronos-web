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
        $adminPassword = $this->adminPassword();

        $devs = User::factory()->can([Can::AccessAdmin, Can::Impersonate, Can::ManageOrganizationCreation])->withOrganization('DevSquad')->create([
            'name'  => 'DevSquad Devs',
            'email' => 'dev@devsquad.com',
            ...$adminPassword,
        ]);

        $devs->currentOrganization?->run(
            fn() => MonitoringSetting::factory()->create(['members_can_delete_screenshots' => true]),
        );

        User::factory()->can([Can::AccessAdmin, Can::Impersonate])->create([
            'name'  => 'Another Admin User',
            'email' => 'another-admin@devsquad.com',
            ...$adminPassword,
        ]);

        User::factory()->count(20)->create();
    }

    /**
     * The configured admin password, or nothing so the factory default applies.
     *
     * @return array{password?: string}
     */
    private function adminPassword(): array
    {
        $password = config('app.seed_admin_password');

        return is_string($password) && $password !== '' ? ['password' => $password] : [];
    }
}
