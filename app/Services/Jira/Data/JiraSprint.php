<?php

declare(strict_types = 1);

namespace App\Services\Jira\Data;

readonly class JiraSprint
{
    public function __construct(
        public int $id,
        public string $name,
    ) {}

    /** @param array<string, mixed> $sprint */
    public static function fromArray(array $sprint): self
    {
        return new self(id: (int) $sprint['id'], name: (string) $sprint['name']);
    }
}
