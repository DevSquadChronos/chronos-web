<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Data;

use Carbon\CarbonImmutable;

readonly class TimeDoctorPendingConnection
{
    /** @param list<TimeDoctorCompany> $companies eligible (owner or admin) companies only */
    public function __construct(
        public string $email,
        public string $password,
        public string $token,
        public ?CarbonImmutable $tokenExpiresAt,
        public array $companies,
    ) {}
}
