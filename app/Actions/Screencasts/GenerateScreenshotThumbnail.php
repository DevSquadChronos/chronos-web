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
        $contents = $this->thumbnailFrom((string) $disk->get($screenshot->path));

        if (is_null($contents)) {
            Log::warning('Could not build a thumbnail for a screenshot.', ['screenshot_id' => $screenshot->id]);

            return;
        }

        $path = $this->thumbnailPathFor($screenshot->path);

        $disk->put($path, $contents);

        $screenshot->update(['thumbnail_path' => $path]);
    }

    private function thumbnailFrom(string $original): ?string
    {
        $thumbnail = $this->resize($original);

        return is_null($thumbnail) ? null : $this->encode($thumbnail);
    }

    private function resize(string $contents): ?GdImage
    {
        $original = $this->decode($contents);

        if (is_null($original)) {
            return null;
        }

        $thumbnail = imagescale($original, min(self::WIDTH, imagesx($original)));

        return $thumbnail instanceof GdImage ? $thumbnail : null;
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

    /**
     * GD can report success while writing an unreadable file (e.g. past WebP's 16383px limit),
     * so the output is only trusted once it decodes back as an image.
     */
    private function encode(GdImage $thumbnail): ?string
    {
        ob_start();

        try {
            $encoded = imagewebp($thumbnail, null, self::QUALITY);
        } catch (ErrorException) {
            $encoded = false;
        } finally {
            $contents = (string) ob_get_clean();
        }

        if (!$encoded || $contents === '' || getimagesizefromstring($contents) === false) {
            return null;
        }

        return $contents;
    }

    private function thumbnailPathFor(string $path): string
    {
        return sprintf('%s/thumbnails/%s.webp', File::dirname($path), File::name($path));
    }
}
