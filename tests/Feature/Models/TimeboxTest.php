<?php

declare(strict_types = 1);

use App\Enums\TimeboxCountMode;
use App\Enums\TimeboxLimitAction;
use App\Enums\TimeboxNotificationKind;
use App\Models\Timebox;

test('wasSent reads the column of the notification kind for the current period', function (string $counts, ?string $sentOn, string $today, bool $expected): void {
    $timebox = new Timebox(['counts' => $counts, 'warning_sent_on' => $sentOn, 'limit_sent_on' => null]);

    expect($timebox->wasSent(TimeboxNotificationKind::Warning, $today))->toBe($expected)
        ->and($timebox->wasSent(TimeboxNotificationKind::Limit, $today))->toBeFalse();
})->with([
    'today, never sent'        => ['today', null, '2026-10-26', false],
    'today, sent today'        => ['today', '2026-10-26', '2026-10-26', true],
    'today, sent yesterday'    => ['today', '2026-10-25', '2026-10-26', false],
    'all time, never sent'     => ['all_time', null, '2026-10-26', false],
    'all time, sent yesterday' => ['all_time', '2026-10-25', '2026-10-26', true],
]);

test('only notify and pause pauses the timer', function (): void {
    expect(TimeboxLimitAction::NotifyAndPause->pausesTimer())->toBeTrue()
        ->and(TimeboxLimitAction::Notify->pausesTimer())->toBeFalse();
});

test('settings cast to their enums and warn before limit defaults to on', function (): void {
    $timebox = new Timebox(['counts' => 'all_time', 'on_limit' => 'notify_and_pause']);

    expect($timebox->counts)->toBe(TimeboxCountMode::AllTime)
        ->and($timebox->on_limit)->toBe(TimeboxLimitAction::NotifyAndPause)
        ->and($timebox->warn_before_limit)->toBeTrue();
});
