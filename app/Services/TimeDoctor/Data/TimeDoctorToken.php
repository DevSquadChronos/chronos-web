<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Data;

use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;

readonly class TimeDoctorToken
{
    public function __construct(
        public string $token,
        public ?CarbonImmutable $expiresAt,
    ) {}

    /** @throws TimeDoctorException when the payload carries no token */
    public static function fromResponse(Response $response): self
    {
        $token     = $response->json('data.token');
        $expiresAt = $response->json('data.expiresAt');

        if (!is_string($token) || $token === '') {
            throw TimeDoctorException::unexpectedResponse();
        }

        return new self($token, TimeDoctorValue::date($expiresAt));
    }
}
