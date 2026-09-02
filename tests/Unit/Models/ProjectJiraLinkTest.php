<?php

declare(strict_types = 1);

use App\Enums\JiraSyncStatus;
use App\Models\ProjectJiraLink;

test('isSyncRunning reflects the sync_status column', function () {
    $idle    = new ProjectJiraLink(['sync_status' => JiraSyncStatus::Idle->value]);
    $running = new ProjectJiraLink(['sync_status' => JiraSyncStatus::Running->value]);

    expect($idle->isSyncRunning())->toBeFalse()
        ->and($running->isSyncRunning())->toBeTrue();
});

test('last_sync_summary casts to an array', function () {
    $link = new ProjectJiraLink(['last_sync_summary' => ['imported' => 3, 'skipped' => 1]]);

    expect($link->last_sync_summary)->toBe(['imported' => 3, 'skipped' => 1]);
});
