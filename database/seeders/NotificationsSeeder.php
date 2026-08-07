<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Dev\Notifications\SeederNotification;
use App\Models\User;
use Illuminate\Database\Seeder;

class NotificationsSeeder extends Seeder
{
    public function run(): void
    {
        User::all()->each(
            fn(User $user) => $user->notify(new SeederNotification())
        );
    }
}
