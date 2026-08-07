<?php

declare(strict_types = 1);

namespace App\Dev\Notifications;

use App\Support\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification;

class SeederNotification extends Notification
{
    /** @return array<int, string> */
    public function via(): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return (new DatabaseNotification())
            ->info()
            ->title('🚀  &nbsp;Random Message for testing')
            ->details([
                'Example 1' => 'any information',
                'Example 2' => 'any data',
                'Example 4' => 'something to say',
            ])
            ->actionButton('Action Button', route('dashboard'))
            ->toArray();
    }
}
