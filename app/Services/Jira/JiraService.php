<?php

declare(strict_types = 1);

namespace App\Services\Jira;

use App\Services\Jira\Data\JiraCredentials;
use App\Services\Jira\Data\JiraProject;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

class JiraService
{
    private const string API_PATH = '/rest/api/3';

    private const int TIMEOUT_SECONDS = 10;

    private const int CONNECT_TIMEOUT_SECONDS = 5;

    private const int RETRY_TIMES = 3;

    private const int RETRY_SLEEP_MILLISECONDS = 100;

    /** @throws JiraConnectionFailed */
    public function fetchProject(JiraCredentials $credentials, string $projectKey): JiraProject
    {
        try {
            $response = $this->authenticatedRequest($credentials)
                ->get($this->projectUrl($credentials, $projectKey));
        } catch (ConnectionException) {
            throw JiraConnectionFailed::siteUnreachable($credentials->siteHost);
        }

        $this->assertSuccessful($response, $credentials, $projectKey);

        return JiraProject::fromResponse($response, $projectKey);
    }

    private function authenticatedRequest(JiraCredentials $credentials): PendingRequest
    {
        return $this->request()->withBasicAuth($credentials->email, $credentials->apiToken);
    }

    private function request(): PendingRequest
    {
        return Http::timeout(self::TIMEOUT_SECONDS)
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->retry(
                self::RETRY_TIMES,
                self::RETRY_SLEEP_MILLISECONDS,
                fn(Throwable $exception) => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException && $exception->response->serverError()),
                throw: false,
            )
            ->acceptJson();
    }

    private function projectUrl(JiraCredentials $credentials, string $projectKey): string
    {
        return $credentials->siteUrl() . self::API_PATH . '/project/' . rawurlencode($projectKey);
    }

    /** @throws JiraConnectionFailed */
    private function assertSuccessful(Response $response, JiraCredentials $credentials, string $projectKey): void
    {
        if ($response->unauthorized() || $response->forbidden()) {
            throw JiraConnectionFailed::invalidCredentials();
        }

        if ($response->notFound()) {
            throw JiraConnectionFailed::projectKeyNotFound($projectKey);
        }

        if ($response->failed()) {
            throw JiraConnectionFailed::siteUnreachable($credentials->siteHost);
        }
    }
}
