<?php

declare(strict_types = 1);

namespace App\Enums;

enum JiraSprintState: string
{
    case Active = 'active';
    case Future = 'future';
    case Closed = 'closed';

    /**
     * Jira always sends the state; a sprint without one is treated as closed so it can never take an issue out of Backlog.
     */
    public static function fromJira(mixed $state): self
    {
        return is_string($state) ? (self::tryFrom(strtolower($state)) ?? self::Closed) : self::Closed;
    }
}
