<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

test('the database rejects a second row with the same client_id (DTT-103)', function (): void {
    $organization = Organization::factory()->create();
    $clientId     = (string) Str::uuid();

    $organization->run(function () use ($clientId): void {
        Screenshot::factory()->withClientId($clientId)->create();

        expect(fn() => Screenshot::factory()->withClientId($clientId)->create())
            ->toThrow(QueryException::class);
    });
});

test('multiple screenshots may all have a null client_id (DTT-103)', function (): void {
    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        Screenshot::factory()->count(2)->create();

        expect(Screenshot::query()->whereNull('client_id')->count())->toBe(2);
    });
});

test('captures of one moment on several displays count once, with the longest capture', function (): void {
    $organization = Organization::factory()->create();

    $screenshots = $organization->run(function (): Collection {
        $entry = TimeEntry::factory()->create();

        return new Collection([
            Screenshot::factory()->lasting(600)->create(['time_entry_id' => $entry->id, 'captured_at' => '2026-09-15T10:00:00Z', 'display_index' => 0]),
            Screenshot::factory()->lasting(300)->create(['time_entry_id' => $entry->id, 'captured_at' => '2026-09-15T10:00:00Z', 'display_index' => 1]),
            Screenshot::factory()->lasting(450)->create(['time_entry_id' => $entry->id, 'captured_at' => '2026-09-15T10:10:00Z', 'display_index' => 0]),
        ]);
    });

    expect(Screenshot::momentCount($screenshots))->toBe(2)
        ->and(Screenshot::momentSeconds($screenshots))->toBe(1_050);
});

test('requesting one display of a moment widens to every display of that moment only', function (): void {
    $organization = Organization::factory()->create();

    [$requested, $expectedIds] = $organization->run(function (): array {
        $entry = TimeEntry::factory()->create();

        $first  = Screenshot::factory()->create(['time_entry_id' => $entry->id, 'captured_at' => '2026-09-15T10:00:00Z', 'display_index' => 0]);
        $second = Screenshot::factory()->create(['time_entry_id' => $entry->id, 'captured_at' => '2026-09-15T10:00:00Z', 'display_index' => 1]);
        Screenshot::factory()->create(['time_entry_id' => $entry->id, 'captured_at' => '2026-09-15T10:10:00Z', 'display_index' => 0]);
        Screenshot::factory()->create(['captured_at' => '2026-09-15T10:00:00Z', 'display_index' => 0]);

        return [new Collection([$second]), [$first->id, $second->id]];
    });

    $moments = $organization->run(fn() => Screenshot::wholeMoments($requested, Screenshot::query()));

    expect($moments->pluck('id')->sort()->values()->all())->toBe($expectedIds);
});

test('an empty request has no moments', function (): void {
    $empty = new Collection();

    expect(Screenshot::wholeMoments($empty, Screenshot::query()))->toBeEmpty()
        ->and(Screenshot::momentCount($empty))->toBe(0)
        ->and(Screenshot::momentSeconds($empty))->toBe(0);
});
