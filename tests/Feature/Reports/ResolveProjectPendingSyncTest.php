<?php

declare(strict_types = 1);

use App\Actions\Reports\ResolveProjectPendingSync;

test('a project in the first bucket has nothing pending', function () {
    expect(new ResolveProjectPendingSync()->handle(3, 36000))->toBe(0)
        ->and(new ResolveProjectPendingSync()->handle(300, 7200))->toBe(0);
});

test('a project in the second bucket has half of its tracked time pending', function () {
    expect(new ResolveProjectPendingSync()->handle(1, 43200))->toBe(21600)
        ->and(new ResolveProjectPendingSync()->handle(4, 7200))->toBe(3600);
});

test('a project in the third bucket has a quarter of its tracked time pending', function () {
    expect(new ResolveProjectPendingSync()->handle(2, 28800))->toBe(7200);
});

test('the pending time is floored to whole minutes and never exceeds the tracked time', function (int $projectId, int $trackedSeconds) {
    $pending = new ResolveProjectPendingSync()->handle($projectId, $trackedSeconds);

    expect($pending % 60)->toBe(0)
        ->and($pending)->toBeLessThanOrEqual($trackedSeconds);
})->with([
    'half bucket, odd seconds'    => [1, 3599],
    'quarter bucket, odd seconds' => [2, 3599],
    'under a minute'              => [1, 59],
    'nothing tracked'             => [2, 0],
]);

test('the same project and time always give the same pending time', function () {
    $action = new ResolveProjectPendingSync();

    expect($action->handle(7, 12345))->toBe($action->handle(7, 12345));
});
