<?php

declare(strict_types = 1);

namespace App\Actions\Users;

use App\Models\User;

class RemoveUserAvatar
{
    public function __construct(private readonly DeleteAvatarFile $deleteAvatarFile) {}

    public function handle(User $user): void
    {
        $path = $user->avatar_path;

        if ($path === null) {
            return;
        }

        $user->forceFill(['avatar_path' => null])->save();

        $this->deleteAvatarFile->handle($user->id, $path);
    }
}
