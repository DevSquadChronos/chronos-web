<?php

declare(strict_types = 1);

use App\Support\Notifications\DatabaseNotification;

test('a notification with only a title serializes to just the title', function (): void {
    $notification = new DatabaseNotification()->title('Import finished');

    $payload = $notification->toArray();

    expect($payload)->toBe(['title' => 'Import finished']);
});

test('a notification with a color and title but no details or action button omits details and route', function (): void {
    $notification = new DatabaseNotification()->warning()->title('Import finished');

    $payload = $notification->toArray();

    expect($payload)->toBe([
        'color' => 'border-yellow-600',
        'title' => 'Import finished',
    ]);
});

test('a fully built notification serializes color, title, details and the action button as route', function (): void {
    $notification = new DatabaseNotification()
        ->success()
        ->title('Import finished')
        ->details(['Rows' => '120', 'Skipped' => '3'])
        ->actionButton('View import', 'https://example.test/imports/7');

    $payload = $notification->toArray();

    expect($payload)->toBe([
        'color'   => 'border-green-600',
        'title'   => 'Import finished',
        'details' => ['Rows' => '120', 'Skipped' => '3'],
        'route'   => ['action' => 'View import', 'path' => 'https://example.test/imports/7'],
    ]);
});
