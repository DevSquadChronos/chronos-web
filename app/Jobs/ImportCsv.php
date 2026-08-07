<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Enums\QueuePriority;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

#[Queue(QueuePriority::LongTimeout->value)]
class ImportCsv implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public string $filepath
    ) {}

    public function handle(): void
    {
        $handle = fopen($this->filepath, 'r');

        if ($handle === false) {
            return;
        }

        try {
            while (!feof($handle)) {
                $row = fgetcsv($handle, escape: '\\');

                if (!$row) {
                    continue;
                }

                ImportCsvRow::dispatch($row);
            }
        } finally {
            fclose($handle);
        }
    }
}
