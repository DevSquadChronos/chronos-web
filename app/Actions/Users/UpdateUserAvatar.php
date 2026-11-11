<?php

declare(strict_types = 1);

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class UpdateUserAvatar
{
    public function __construct(private readonly DeleteAvatarFile $deleteAvatarFile) {}

    /**
     * Stores the new icon first, so the user keeps the previous one if anything fails.
     */
    public function handle(User $user, UploadedFile $file): void
    {
        $disk = Storage::disk(config('filesystems.default'));

        $newPath = $disk->putFile('avatars/' . $user->id, $file, ['mimetype' => $file->getMimeType()]);

        if ($newPath === false) {
            throw new RuntimeException('Could not store the profile icon for user ' . $user->id . '.');
        }

        $previousPath = $user->avatar_path;

        try {
            $user->forceFill(['avatar_path' => $newPath])->save();
        } catch (Throwable $exception) {
            $this->deleteAvatarFile->handle($user->id, $newPath);

            throw $exception;
        }

        if ($previousPath !== null) {
            $this->deleteAvatarFile->handle($user->id, $previousPath);
        }
    }
}
