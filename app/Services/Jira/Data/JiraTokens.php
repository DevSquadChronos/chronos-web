<?php

declare(strict_types = 1);

namespace App\Services\Jira\Data;

use App\Services\Jira\Exceptions\JiraConnectionFailed;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;

readonly class JiraTokens
{
    public function __construct(
        public string $accessToken,
        public string $refreshToken,
        public CarbonImmutable $expiresAt,
    ) {}

    /** @throws JiraConnectionFailed when the payload carries no tokens */
    public static function fromResponse(Response $response): self
    {
        $accessToken  = $response->json('access_token');
        $refreshToken = $response->json('refresh_token');
        $expiresIn    = $response->json('expires_in');

        if (!is_string($accessToken) || !is_string($refreshToken) || !is_int($expiresIn)) {
            throw JiraConnectionFailed::authorizationFailed();
        }

        return new self($accessToken, $refreshToken, CarbonImmutable::now()->addSeconds($expiresIn));
    }
}
