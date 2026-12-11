<?php

declare(strict_types = 1);

namespace App\Actions\Screencasts;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class GenerateCaptureUrl
{
    /**
     * Each URL is signed for twice as long as it is cached, so one served from the cache is valid for at least an hour.
     * Reusing the same URL lets the browser cache the image instead of downloading it again on every visit.
     */
    private const int CACHE_MINUTES = 60;

    public function handle(string $disk, string $path): string
    {
        return Cache::remember(
            "capture-url:$disk:$path",
            now()->addMinutes(self::CACHE_MINUTES),
            fn(): string => Storage::disk($disk)->temporaryUrl($path, now()->addMinutes(self::CACHE_MINUTES * 2)),
        );
    }
}
