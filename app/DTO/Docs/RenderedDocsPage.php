<?php

declare(strict_types = 1);

namespace App\DTO\Docs;

class RenderedDocsPage
{
    /**
     * @param list<array{id: string, text: string, level: int}> $headings
     */
    public function __construct(
        public readonly string $html,
        public readonly array $headings,
    ) {}
}
