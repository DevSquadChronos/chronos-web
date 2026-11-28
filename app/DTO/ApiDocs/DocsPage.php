<?php

declare(strict_types = 1);

namespace App\DTO\ApiDocs;

class DocsPage
{
    public function __construct(
        public readonly string $slug,
        public readonly string $title,
        public readonly string $section,
        public readonly int $sectionPosition,
        public readonly int $order,
        public readonly ?string $description,
        public readonly string $path,
        public readonly string $body,
        public readonly ?string $group = null,
    ) {}
}
