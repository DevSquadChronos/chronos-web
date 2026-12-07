<?php

declare(strict_types = 1);

namespace App\Enums;

enum SecurityEventType: string
{
    case Command = 'command';
    case Device  = 'device';
    case Pattern = 'pattern';

    public function label(): string
    {
        return match ($this) {
            self::Command => __('Command'),
            self::Device  => __('Device'),
            self::Pattern => __('Pattern'),
        };
    }

    /**
     * Git remote changes are listed with commands, since both come from the person's terminal.
     *
     * @return list<SuspiciousActivityPattern>
     */
    public function patterns(): array
    {
        return match ($this) {
            self::Command => [SuspiciousActivityPattern::SuspiciousCommand, SuspiciousActivityPattern::GitRemoteChanged],
            self::Device  => [SuspiciousActivityPattern::ExternalDevice],
            self::Pattern => [SuspiciousActivityPattern::ArtificialActivity],
        };
    }
}
