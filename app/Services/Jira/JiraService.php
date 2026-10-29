<?php

declare(strict_types = 1);

namespace App\Services\Jira;

use App\Services\Jira\Data\JiraBoard;
use App\Services\Jira\Data\JiraCredentials;
use App\Services\Jira\Data\JiraIssue;
use App\Services\Jira\Data\JiraProject;
use App\Services\Jira\Data\JiraSprint;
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
     * Every field defined on the Jira site, used to discover the story-point field.
     *
     * @return array<int, array{id: string, name: string}>
     *
     * @throws JiraConnectionFailed
     */
    public function fetchFields(JiraCredentials $credentials): array
    {
        try {
            $response = $this->authenticatedRequest($credentials)
                ->get($credentials->siteUrl() . '/rest/api/3/field');
        } catch (ConnectionException) {
            throw JiraConnectionFailed::siteUnreachable($credentials->siteHost);
        }

        if ($response->unauthorized() || $response->forbidden()) {
            throw JiraConnectionFailed::invalidCredentials();
        }

        if ($response->failed()) {
            throw JiraConnectionFailed::siteUnreachable($credentials->siteHost);
        }

        $payload = $response->json();
        $fields  = [];

        foreach (is_array($payload) ? $payload : [] as $field) {
            if (!is_array($field)) {
                continue;
            }

            $id   = $field['id'] ?? null;
            $name = $field['name'] ?? null;

            if (is_string($id) && is_string($name)) {
                $fields[] = ['id' => $id, 'name' => $name];
            }
        }

        return $fields;
    }

    /**
     * @return array<int, JiraBoard>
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
            static fn(array $board): JiraBoard => JiraBoard::fromArray($board),
            $values,
        ));
    }

    /**
     * @return array<int, JiraSprint>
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
            static fn(array $sprint): JiraSprint => JiraSprint::fromArray($sprint),
            $values,
        ));
    }

    /**
     * @return array{issues: array<int, JiraIssue>, isLast: bool}
     *
     * @throws JiraConnectionFailed
     */
    public function fetchSprintIssuesPage(JiraCredentials $credentials, string $sprintId, int $startAt, ?string $storyPointsField = null): array
    {
        try {
            $response = $this->authenticatedRequest($credentials)
                ->get($this->sprintIssuesUrl($credentials, $sprintId, $startAt, $storyPointsField));
        } catch (ConnectionException) {
            throw JiraConnectionFailed::siteUnreachable($credentials->siteHost);
        }

        if ($response->unauthorized() || $response->forbidden()) {
            throw JiraConnectionFailed::invalidCredentials();
        }

        if ($response->failed()) {
            throw JiraConnectionFailed::siteUnreachable($credentials->siteHost);
        }

        $page = $response->json('issues');

        $issues = is_array($page) ? array_values(array_map(
            /** @param array<string, mixed> $issue */
            static fn(array $issue): JiraIssue => JiraIssue::fromArray($issue, $storyPointsField),
            $page,
        )) : [];

        return ['issues' => $issues, 'isLast' => $response->json('isLast') === true || $issues === []];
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

    private function sprintIssuesUrl(JiraCredentials $credentials, string $sprintId, int $startAt, ?string $storyPointsField): string
    {
        $storyPointsField ??= (string) config('jira.story_points_field');

        $fields = 'summary,description,assignee,reporter,timeoriginalestimate,' . rawurlencode($storyPointsField);

        return $credentials->siteUrl() . self::AGILE_API_PATH
            . '/sprint/' . rawurlencode($sprintId)
            . '/issue?startAt=' . $startAt . '&maxResults=50&fields=' . $fields;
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
