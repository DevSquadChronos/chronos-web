<?php

declare(strict_types = 1);

namespace App\Actions\Auth;

use App\Models\SigningKey;
use App\Models\User;

class RotateSigningKey
{
    public function handle(User $user): void
    {
        SigningKey::query()->where('user_id', $user->id)->delete();
    }
}
