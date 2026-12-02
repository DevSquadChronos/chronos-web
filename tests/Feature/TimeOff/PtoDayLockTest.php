<?php

declare(strict_types = 1);

use App\Models\PtoRequest;
use App\Support\PtoDayLock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

function ptoDayLockKey(int | string $organizationId, int | string $userId, string $date): string
{
    return "pto-day:{$organizationId}:{$userId}:{$date}";
}

test('it holds the lock of every day while running and releases them afterwards', function (): void {
    $heldWhileRunning = [];

    PtoDayLock::run(1, 2, ['2026-12-08', '2026-12-07', '2026-12-07'], function () use (&$heldWhileRunning): void {
        $heldWhileRunning = array_map(fn(string $date): bool => !Cache::lock(ptoDayLockKey(1, 2, $date), 1)->get(), ['2026-12-07', '2026-12-08']);
    });

    expect($heldWhileRunning)->toBe([true, true])
        ->and(Cache::lock(ptoDayLockKey(1, 2, '2026-12-07'), 1)->get())->toBeTrue()
        ->and(Cache::lock(ptoDayLockKey(1, 2, '2026-12-08'), 1)->get())->toBeTrue();
});

test('it releases the locks when the callback throws', function (): void {
    expect(fn() => PtoDayLock::run(1, 2, ['2026-12-07'], fn() => throw new RuntimeException('boom')))->toThrow(RuntimeException::class)
        ->and(Cache::lock(ptoDayLockKey(1, 2, '2026-12-07'), 1)->get())->toBeTrue();
});

test('approving a request holds the shared lock of each day while the pto entries are inserted', function (): void {
    [$organization, $approver, $requester] = approvalFixture();
    $batchId                               = (string) Str::uuid();
    $requests                              = $organization->run(fn() => collect(['2026-12-07', '2026-12-08'])->map(fn(string $date) => PtoRequest::factory()->create([
        'user_id' => $requester->id, 'batch_id' => $batchId, 'date' => $date, 'expected_seconds' => 8 * 3600,
    ])));

    $heldOnInsert = [];

    DB::listen(function ($query) use (&$heldOnInsert, $organization, $requester): void {
        if (str_contains($query->sql, 'insert into `time_entries`') && $heldOnInsert === []) {
            $heldOnInsert = array_map(
                fn(string $date): bool => !Cache::lock(ptoDayLockKey($organization->id, $requester->id, $date), 1)->get(),
                ['2026-12-07', '2026-12-08'],
            );
        }
    });

    actingAs($approver)
        ->post(route('timeOff.approve', ['organization' => $organization->slug, 'ptoRequest' => $requests->first()->id]))
        ->assertRedirect();

    expect($heldOnInsert)->toBe([true, true]);
});
