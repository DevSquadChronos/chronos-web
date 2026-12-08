<?php

declare(strict_types = 1);

namespace App\Enums;

enum ProjectsTab: string
{
    case All      = 'all';
    case Active   = 'active';
    case Archived = 'archived';

    /** The project status this tab lists; null lists every project. */
    public function status(): ?ProjectStatus
    {
        return match ($this) {
            self::Active   => ProjectStatus::Active,
            self::Archived => ProjectStatus::Archived,
            self::All      => null,
        };
    }
}
