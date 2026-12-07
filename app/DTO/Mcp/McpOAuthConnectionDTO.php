<?php

declare(strict_types = 1);

namespace App\DTO\Mcp;

use Carbon\CarbonImmutable;

class McpOAuthConnectionDTO
{
    public function __construct(
        public readonly string $clientId,
        public readonly string $name,
        public readonly ?CarbonImmutable $connectedAt,
        public readonly ?CarbonImmutable $lastUsedAt,
    ) {}
}
