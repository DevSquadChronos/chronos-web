<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\JiraConnection;
use App\Models\User;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use App\Services\Jira\JiraService;
use Illuminate\Database\UniqueConstraintViolationException;

class ConnectJira
{
    public function __construct(private readonly JiraService $jira) {}

    /** @throws JiraConnectionFailed */
    public function handle(User $user, string $site, string $code): JiraConnection
    {
        $tokens  = $this->jira->exchangeCode($code);
        $cloudId = $this->jira->findCloudId($tokens->accessToken, $site);

        if (JiraConnection::query()->exists()) {
            throw JiraConnectionFailed::alreadyConnected();
        }

        try {
            return JiraConnection::query()->create([
                'connected_by_user_id' => $user->id,
                'site'                 => $site,
                'cloud_id'             => $cloudId,
                'access_token'         => $tokens->accessToken,
                'refresh_token'        => $tokens->refreshToken,
                'token_expires_at'     => $tokens->expiresAt,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw JiraConnectionFailed::alreadyConnected();
        }
    }
}
