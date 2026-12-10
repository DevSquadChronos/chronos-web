<?php

declare(strict_types = 1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('estimates-exports:prune {--dry-run : Count the expired files without deleting anything}')]
#[Description('Delete estimates export files older than their download link')]
class PruneEstimatesExports extends Command
{
    public function handle(): int
    {
        $cutoff = now()->subDays((int) config('reports.estimates_export.link_days'))->getTimestamp();

        $expired = collect(Storage::directories('exports'))
            ->flatMap(fn(string $organizationDirectory): array => Storage::files("{$organizationDirectory}/estimates"))
            ->filter(fn(string $path): bool => rescue(fn(): int => Storage::lastModified($path), PHP_INT_MAX, report: false) <= $cutoff)
            ->values();

        if ($this->option('dry-run')) {
            $this->info("{$expired->count()} estimates export file(s) would be deleted.");

            return self::SUCCESS;
        }

        Storage::delete($expired->all());

        $this->info("Pruned {$expired->count()} estimates export file(s).");

        return self::SUCCESS;
    }
}
