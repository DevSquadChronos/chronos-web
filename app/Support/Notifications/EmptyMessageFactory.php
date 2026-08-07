<?php

declare(strict_types = 1);

namespace App\Support\Notifications;

class EmptyMessageFactory
{
    public function handle(): string
    {
        return collect([
            'Time to dance! No new notifications, just happy tunes in advance!',
            'Not to burst your bubble, but no notifications causing trouble!',
            'Drumroll, please! No notifications, just pure tranquility!',
            'Hear ye, hear ye! No notifications, just blissful serenity!',
            'Drumroll, please! No notifications, just blissful peace!',
            'Happy news! No notifications, let the joy increase!',
            'Clear skies ahead! No notifications, just smooth sailing instead!',
            'Shhh... No notifications, let tranquility spread!',
            'Party of calmness! No notifications, just good vibes to embed!',
            'Silence is golden! No notifications, enjoy a quiet thread!',
            'Alert-free zone! No notifications, relax and rest your head!',
            'Happy harmony! No notifications, let cheerful melodies spread!',
            'Notification-free fiesta! Celebrate, no interruptions ahead!',
            'In the land of peace! No notifications, let happiness be fed!',
        ])->random();
    }
}
