<?php

declare(strict_types = 1);

namespace App\Actions\Users;

use App\Enums\Language;
use App\Models\User;

class UpdateUserLanguage
{
    public function handle(User $user, Language $language): User
    {
        $user->update(['language' => $language]);

        return $user;
    }
}
