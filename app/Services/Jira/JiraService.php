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

    private const string AGILE_API_PATH = '/rest/agile/1.0';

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

    /**
     * @return array<int, array{id: string, name: string}>
     *
     * @throws JiraConnectionFailed
     */
    public function fetchBoards(JiraCredentials $credentials, string $projectKey): array
    {
        try {
            $response = $this->authenticatedRequest($credentials)
                ->get($this->boardsUrl($credentials, $projectKey));
        } catch (ConnectionException) {
            throw JiraConnectionFailed::siteUnreachable($credentials->siteHost);
        }

        if ($response->failed()) {
            throw JiraConnectionFailed::siteUnreachable($credentials->siteHost);
        }

        $values = $response->json('values');

        if (!is_array($values)) {
            return [];
        }

        return array_values(array_map(
            /** @param array<string, mixed> $board */
            static fn(array $board): array => [
                'id'   => (string) $board['id'],
                'name' => (string) $board['name'],
            ],
            $values,
        ));
    }

    /**
     * @return array<int, array{id: int, name: string}>
     *
     * @throws JiraConnectionFailed
     */
    public function fetchActiveSprints(JiraCredentials $credentials, string $boardId): array
    {
        try {
            $response = $this->authenticatedRequest($credentials)
                ->get($this->activeSprintsUrl($credentials, $boardId));
        } catch (ConnectionException) {
            throw JiraConnectionFailed::siteUnreachable($credentials->siteHost);
        }

        if ($response->unauthorized() || $response->forbidden()) {
            throw JiraConnectionFailed::invalidCredentials();
        }

        if ($response->failed()) {
            throw JiraConnectionFailed::siteUnreachable($credentials->siteHost);
        }

        $values = $response->json('values');

        if (!is_array($values)) {
            return [];
        }

        return array_values(array_map(
            /** @param array<string, mixed> $sprint */
            static fn(array $sprint): array => [
                'id'   => (int) $sprint['id'],
                'name' => (string) $sprint['name'],
            ],
            $values,
        ));
    }

    /**
     * @return array{issues: mixed, isLast: mixed}
     *
     * @throws JiraConnectionFailed
     */
    public function fetchSprintIssuesPage(JiraCredentials $credentials, string $sprintId, int $startAt): array
    {
        try {
            $response = $this->authenticatedRequest($credentials)
                ->get($this->sprintIssuesUrl($credentials, $sprintId, $startAt));
        } catch (ConnectionException) {
            throw JiraConnectionFailed::siteUnreachable($credentials->siteHost);
        }

        if ($response->unauthorized() || $response->forbidden()) {
            throw JiraConnectionFailed::invalidCredentials();
        }

        if ($response->failed()) {
            throw JiraConnectionFailed::siteUnreachable($credentials->siteHost);
        }

        return ['issues' => $response->json('issues'), 'isLast' => $response->json('isLast')];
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

    private function boardsUrl(JiraCredentials $credentials, string $projectKey): string
    {
        return $credentials->siteUrl() . self::AGILE_API_PATH . '/board?projectKeyOrId=' . rawurlencode($projectKey);
    }

    private function activeSprintsUrl(JiraCredentials $credentials, string $boardId): string
    {
        return $credentials->siteUrl() . self::AGILE_API_PATH
            . '/board/' . rawurlencode($boardId) . '/sprint?state=active';
    }

    private function sprintIssuesUrl(JiraCredentials $credentials, string $sprintId, int $startAt): string
    {
        return $credentials->siteUrl() . self::AGILE_API_PATH
            . '/sprint/' . rawurlencode($sprintId)
            . '/issue?startAt=' . $startAt . '&maxResults=50&fields=summary,description,assignee';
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
