<?php

declare(strict_types = 1);

namespace Database\Seeders\Production;

use App\Enums\Can;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class UsersSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('app.seed_admin_password');

        if (!is_string($password) || $password === '') {
            throw new RuntimeException('Set SEED_ADMIN_PASSWORD before seeding the production admin user.');
        }

        $admin = User::query()->updateOrCreate(
            ['email' => 'dev@devsquad.com'],
            [
                'name'              => 'DevSquad Devs',
                'password'          => $password,
                'email_verified_at' => now(),
            ],
        );

        $admin->givePermissionTo([Can::AccessAdmin, Can::Impersonate, Can::ManageOrganizationCreation]);
    }
}
