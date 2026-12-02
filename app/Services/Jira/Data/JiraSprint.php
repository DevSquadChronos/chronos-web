<?php

declare(strict_types = 1);

namespace App\Services\Jira\Data;

use App\Enums\JiraSprintState;
use Carbon\CarbonImmutable;

readonly class JiraSprint
{
    public function __construct(
        public string $id,
        public string $name,
        public JiraSprintState $state,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $endedAt,
    ) {}
}
