<?php

declare(strict_types = 1);

namespace App\Services\Jira;

use App\Exceptions\Jira\JiraConnectionFailed;
use App\Support\JiraSite;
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

    /**
     * Fetch a Jira project with the given credentials, proving they are valid.
     *
     * @return array{id: string, key: string, name: string}
     *
     * @throws JiraConnectionFailed
     */
    public function fetchProject(string $site, string $email, string $apiToken, string $projectKey): array
    {
        try {
            $response = $this->authenticatedRequest($email, $apiToken)
                ->get($this->projectUrl($site, $projectKey));
        } catch (ConnectionException) {
            throw JiraConnectionFailed::siteUnreachable(JiraSite::host($site));
        }

        $this->assertSuccessful($response, $site, $projectKey);

        return $this->toProject($response, $projectKey);
    }

    private function authenticatedRequest(string $email, string $apiToken): PendingRequest
    {
        return $this->request()->withBasicAuth($email, $apiToken);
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

    private function projectUrl(string $site, string $projectKey): string
    {
        return JiraSite::url($site) . self::API_PATH . '/project/' . rawurlencode($projectKey);
    }

    /** @throws JiraConnectionFailed */
    private function assertSuccessful(Response $response, string $site, string $projectKey): void
    {
        if ($response->unauthorized() || $response->forbidden()) {
            throw JiraConnectionFailed::invalidCredentials();
        }

        if ($response->notFound()) {
            throw JiraConnectionFailed::projectKeyNotFound($projectKey);
        }

        if ($response->failed()) {
            throw JiraConnectionFailed::siteUnreachable(JiraSite::host($site));
        }
    }

    /**
     * @return array{id: string, key: string, name: string}
     *
     * @throws JiraConnectionFailed
     */
    private function toProject(Response $response, string $projectKey): array
    {
        $id   = $response->json('id');
        $key  = $response->json('key');
        $name = $response->json('name');

        if (!is_scalar($id) || !is_string($key)) {
            throw JiraConnectionFailed::projectKeyNotFound($projectKey);
        }

        return [
            'id'   => (string) $id,
            'key'  => $key,
            'name' => is_string($name) ? $name : $key,
        ];
    }
}
