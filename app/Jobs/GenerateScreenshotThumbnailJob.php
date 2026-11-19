<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Actions\Screencasts\GenerateScreenshotThumbnail;
use App\Enums\QueuePriority;
use App\Models\Screenshot;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateScreenshotThumbnailJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly Screenshot $screenshot)
    {
        $this->onQueue(QueuePriority::LowPriority->value);
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [5, 30, 120];
    }

    public function handle(GenerateScreenshotThumbnail $generateScreenshotThumbnail): void
    {
        $generateScreenshotThumbnail->handle($this->screenshot);
    }
}
