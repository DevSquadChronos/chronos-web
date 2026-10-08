<?php

declare(strict_types = 1);

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('users.{id}', fn(User $user, string $id): bool => (string) $user->id === $id);
