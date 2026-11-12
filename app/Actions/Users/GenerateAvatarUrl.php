<?php

declare(strict_types = 1);

namespace App\Actions\Users;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use LogicException;

class GenerateAvatarUrl
{
    private ?FilesystemAdapter $signingDisk = null;

    public function handle(string $path): string
    {
        $defaultDisk    = config()->string('filesystems.default');
        $publicEndpoint = config('filesystems.disks.s3.public_endpoint');

        if ($defaultDisk !== 's3' || !is_string($publicEndpoint) || $publicEndpoint === '') {
            return Storage::disk($defaultDisk)->temporaryUrl($path, now()->addHour());
        }

        if (is_null($this->signingDisk)) {
            /** @var array<string, mixed> $diskConfig */
            $diskConfig = config('filesystems.disks.s3');

            $signingDisk = Storage::build([
                ...$diskConfig,
                'endpoint'      => $publicEndpoint,
                'temporary_url' => null,
            ]);

            if (!$signingDisk instanceof FilesystemAdapter) {
                throw new LogicException('The avatar signing disk does not support temporary URLs.');
            }

            $this->signingDisk = $signingDisk;
        }

        return $this->signingDisk->temporaryUrl($path, now()->addHour());
    }
}
