<?php

declare(strict_types = 1);

namespace App\Console\Commands;

use App\Jobs\GenerateScreenshotThumbnailJob;
use App\Models\Organization;
use App\Models\Screenshot;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

#[Signature('screencasts:generate-thumbnails')]
#[Description('Queue a thumbnail for every stored screencast that does not have one yet')]
class GenerateScreenshotThumbnails extends Command
{
    public function handle(): int
    {
        $queued = 0;

        Organization::query()->each(function (Organization $organization) use (&$queued): void {
            $queued += $organization->run(fn(): int => $this->queueMissingThumbnails());
        });

        $this->info("Queued $queued screencast thumbnail(s).");

        return self::SUCCESS;
    }

    /** Runs inside the organization's tenancy, so the jobs carry it to the queue. */
    private function queueMissingThumbnails(): int
    {
        $queued = 0;

        Screenshot::query()
            ->withTrashed()
            ->whereNull('thumbnail_path')
            ->whereNotNull('path')
            ->chunkById(500, function (Collection $screenshots) use (&$queued): void {
                $screenshots->each(fn(Screenshot $screenshot) => GenerateScreenshotThumbnailJob::dispatch($screenshot));

                $queued += $screenshots->count();
            });

        return $queued;
    }
}
