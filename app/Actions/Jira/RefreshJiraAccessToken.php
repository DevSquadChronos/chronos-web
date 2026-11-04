<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\JiraConnection;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use App\Services\Jira\JiraService;

class RefreshJiraAccessToken
{
    private const int REFRESH_BEFORE_EXPIRY_SECONDS = 60;

    public function __construct(private readonly JiraService $jira) {}

    /** @throws JiraConnectionFailed */
    public function handle(JiraConnection $connection): string
    {
        if ($connection->token_expires_at->isAfter(now()->addSeconds(self::REFRESH_BEFORE_EXPIRY_SECONDS))) {
            return $connection->access_token;
        }

        $tokens = $this->jira->refreshTokens($connection->refresh_token);

        $connection->update([
            'access_token'     => $tokens->accessToken,
            'refresh_token'    => $tokens->refreshToken,
            'token_expires_at' => $tokens->expiresAt,
        ]);

        return $tokens->accessToken;
    }
}
