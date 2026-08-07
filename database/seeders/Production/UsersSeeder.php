<?php

declare(strict_types = 1);

namespace Database\Seeders\Production;

use App\Models\User;
use Illuminate\Database\Seeder;

class UsersSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->create([
            'name'     => 'DevSquad Devs',
            'email'    => 'dev@devsquad.com',
            'password' => bcrypt('ASDHoiqwhd123!@#'),
        ]);
    }
}
