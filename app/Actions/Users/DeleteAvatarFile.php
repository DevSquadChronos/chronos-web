<?php

declare(strict_types = 1);

namespace App\Actions\Users;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class DeleteAvatarFile
{
    /**
     * A file that cannot be deleted is logged and left behind, never shown to the user.
     */
    public function handle(int $userId, string $path): void
    {
        try {
            Storage::disk(config('filesystems.default'))->delete($path);
        } catch (Throwable $exception) {
            Log::error('Could not delete a profile icon file.', [
                'user_id'   => $userId,
                'path'      => $path,
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
