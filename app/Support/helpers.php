<?php

declare(strict_types = 1);

use App\Models\User;

function user(): ?User
{
    if (auth()->check()) {
        return auth()->user();
    }

    return null;
}
