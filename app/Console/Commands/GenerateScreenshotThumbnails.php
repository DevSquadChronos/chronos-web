<?php

declare(strict_types = 1);

namespace App\Console\Commands;

use App\Jobs\GenerateScreenshotThumbnailJob;
use App\Models\Screenshot;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Stancl\Tenancy\Database\TenantScope;

#[Signature('screencasts:generate-thumbnails')]
#[Description('Queue a thumbnail for every stored screencast that does not have one yet')]
class GenerateScreenshotThumbnails extends Command
{
    public function handle(): int
    {
        $queued = 0;

        Screenshot::query()
            ->withoutGlobalScope(TenantScope::class)
            ->withTrashed()
            ->whereNull('thumbnail_path')
            ->whereNotNull('path')
            ->chunkById(500, function (Collection $screenshots) use (&$queued): void {
                $screenshots->each(fn(Screenshot $screenshot) => GenerateScreenshotThumbnailJob::dispatch($screenshot));

                $queued += $screenshots->count();
            });

        $this->info("Queued {$queued} screencast thumbnail(s).");

        return self::SUCCESS;
    }
}
