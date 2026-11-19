<?php

declare(strict_types = 1);

namespace App\Actions\Screencasts;

use App\Models\Screenshot;
use ErrorException;
use GdImage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use ValueError;

class GenerateScreenshotThumbnail
{
    /** Wide enough for the largest grid card on a 2x display; the viewer keeps loading the original. */
    public const int WIDTH = 960;

    private const int QUALITY = 75;

    public function handle(Screenshot $screenshot): void
    {
        if (is_null($screenshot->disk) || is_null($screenshot->path)) {
            return;
        }

        $disk     = Storage::disk($screenshot->disk);
        $original = $this->decode((string) $disk->get($screenshot->path));

        if (!$original instanceof GdImage) {
            Log::warning('Could not decode a screenshot to build its thumbnail.', ['screenshot_id' => $screenshot->id]);

            return;
        }

        $thumbnail = imagescale($original, min(self::WIDTH, imagesx($original)));

        if (!$thumbnail instanceof GdImage) {
            Log::warning('Could not resize a screenshot to build its thumbnail.', ['screenshot_id' => $screenshot->id]);

            return;
        }

        ob_start();
        imagewebp($thumbnail, null, self::QUALITY);
        $contents = (string) ob_get_clean();

        $path = $this->thumbnailPathFor($screenshot->path);

        $disk->put($path, $contents);

        $screenshot->update(['thumbnail_path' => $path]);
    }

    private function decode(string $contents): ?GdImage
    {
        try {
            $image = imagecreatefromstring($contents);
        } catch (ErrorException | ValueError) {
            return null;
        }

        return $image instanceof GdImage ? $image : null;
    }

    private function thumbnailPathFor(string $path): string
    {
        return sprintf('%s/thumbnails/%s.webp', File::dirname($path), File::name($path));
    }
}
