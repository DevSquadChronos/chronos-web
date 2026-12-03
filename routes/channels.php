<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('users.{id}', fn(User $user, string $id): bool => (string) $user->id === $id);

Broadcast::channel('organizations.{id}.time-doctor.progress', function (User $user, string $id): bool {
    $organization = ctype_digit($id) && (string) (int) $id === $id ? Organization::query()->find((int) $id) : null;

    return $organization instanceof Organization && $user->can('manageIntegrations', $organization);
});
