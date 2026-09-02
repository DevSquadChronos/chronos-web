<?php

declare(strict_types = 1);

namespace App\Services\Jira\Data;

readonly class JiraBoard
{
    public function __construct(
        public string $id,
        public string $name,
    ) {}

    /** @param array<string, mixed> $board */
    public static function fromArray(array $board): self
    {
        return new self(id: (string) $board['id'], name: (string) $board['name']);
    }
}
