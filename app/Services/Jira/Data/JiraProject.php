<?php

declare(strict_types = 1);

namespace App\Services\Jira\Data;

readonly class JiraProject
{
    public function __construct(
        public string $id,
        public string $key,
        public string $name,
    ) {}

    /** @param array<string, mixed> $project */
    public static function fromArray(array $project): self
    {
        $key  = (string) $project['key'];
        $name = $project['name'] ?? null;

        return new self(
            id: (string) $project['id'],
            key: $key,
            name: is_string($name) ? $name : $key,
        );
    }
}
