<?php

declare(strict_types = 1);

use Illuminate\Support\Facades\Storage;

function estimatesExportFile(string $path, int $daysOld): void
{
    Storage::put($path, 'csv');
    touch(Storage::path($path), now()->subDays($daysOld)->getTimestamp());
}

beforeEach(function (): void {
    Storage::fake();

    estimatesExportFile('exports/1/estimates/expired.csv', 8);
    estimatesExportFile('exports/2/estimates/expired.csv', 30);
    estimatesExportFile('exports/1/estimates/fresh.csv', 6);
    estimatesExportFile('exports/1/other/old.csv', 30);
    estimatesExportFile('reports/old.csv', 30);
});

test('expired estimates exports in every organization are deleted and everything else is kept', function (): void {
    $this->artisan('estimates-exports:prune')
        ->expectsOutput('Pruned 2 estimates export file(s).')
        ->assertSuccessful();

    expect(Storage::allFiles())->toEqualCanonicalizing(['exports/1/estimates/fresh.csv', 'exports/1/other/old.csv', 'reports/old.csv']);
});

test('a file deleted by its own deletion job during the prune is skipped and the rest are still pruned', function (): void {
    $disk = Storage::disk();

    $racingDisk = Mockery::mock($disk);
    $racingDisk->shouldReceive('lastModified')->andReturnUsing(function (string $path) use ($disk): int {
        if ($path === 'exports/2/estimates/expired.csv') {
            $disk->delete($path);
        }

        return $disk->lastModified($path);
    });

    Storage::set(config('filesystems.default'), $racingDisk);

    $this->artisan('estimates-exports:prune')
        ->expectsOutput('Pruned 1 estimates export file(s).')
        ->assertSuccessful();

    expect(Storage::allFiles())->toEqualCanonicalizing(['exports/1/estimates/fresh.csv', 'exports/1/other/old.csv', 'reports/old.csv']);
});

test('a dry run only counts the expired estimates exports', function (): void {
    $this->artisan('estimates-exports:prune', ['--dry-run' => true])
        ->expectsOutput('2 estimates export file(s) would be deleted.')
        ->assertSuccessful();

    expect(Storage::allFiles())->toHaveCount(5);
});
