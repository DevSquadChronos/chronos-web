<?php

declare(strict_types = 1);

namespace App\Actions\Tracking;

use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UploadScreenshot
{
    /**
     * @return array{disk: string, path: string}
     */
    public function handle(
        Organization $organization,
        User $user,
        UploadedFile $file,
        string $clientId,
    ): array {
        $existing = Screenshot::query()->where('client_id', $clientId)->where('user_id', $user->id)->first();

        $path = $existing instanceof Screenshot ? $existing->path : sprintf(
            '%s/screenshot/%d-%s/%s.%s',
            $organization->slug,
            $user->id,
            Str::slug($user->name),
            $clientId,
            $file->extension(),
        );

        $disk = config('filesystems.default');

        Storage::disk($disk)->put($path, File::get($file->getRealPath()));

        return ['disk' => $disk, 'path' => $path];
    }
}
