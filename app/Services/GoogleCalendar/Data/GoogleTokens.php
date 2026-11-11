<?php

declare(strict_types = 1);

namespace App\Services\GoogleCalendar\Data;

use App\Services\GoogleCalendar\Exceptions\GoogleCalendarConnectionFailed;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;

readonly class GoogleTokens
{
    public function __construct(
        public string $accessToken,
        public CarbonImmutable $expiresAt,
    ) {}

    /** @throws GoogleCalendarConnectionFailed when the payload carries no access token */
    public static function fromResponse(Response $response): self
    {
        $accessToken = $response->json('access_token');
        $expiresIn   = $response->json('expires_in');

        if (!is_string($accessToken) || $accessToken === '' || !is_int($expiresIn)) {
            throw GoogleCalendarConnectionFailed::unreachable();
        }

        return new self($accessToken, CarbonImmutable::now()->addSeconds($expiresIn));
    }
}
