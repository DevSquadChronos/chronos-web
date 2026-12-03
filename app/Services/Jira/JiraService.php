<?php

declare(strict_types = 1);

namespace App\Services\Jira;

use App\Services\Jira\Data\JiraIssue;
use App\Services\Jira\Data\JiraProject;
use App\Services\Jira\Data\JiraSprint;
use App\Services\Jira\Data\JiraTokens;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use App\Services\Jira\Support\JiraSite;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class JiraService
{
    private const string AUTHORIZE_URL = 'https://auth.atlassian.com/authorize';

    private const string TOKEN_URL = 'https://auth.atlassian.com/oauth/token';

    private const string ACCESSIBLE_RESOURCES_URL = 'https://api.atlassian.com/oauth/token/accessible-resources';

    private const string API_URL = 'https://api.atlassian.com/ex/jira/';

    private const string API_PATH = '/rest/api/3';

    private const string SCOPE = 'read:jira-work offline_access';

    private const string STORY_POINTS_SCHEMA = 'com.pyxis.greenhopper.jira:jsw-story-points';

    private const string STORY_POINTS_NAME = 'Story Points';

    private const string SPRINT_SCHEMA = 'com.pyxis.greenhopper.jira:gh-sprint';

    private const string SPRINT_NAME = 'Sprint';

    private const int PROJECTS_PAGE_SIZE = 50;

    private const int ISSUES_PAGE_SIZE = 100;

    private const int TIMEOUT_SECONDS = 10;

    private const int CONNECT_TIMEOUT_SECONDS = 5;

    private const int RETRY_TIMES = 3;

    private const int RETRY_SLEEP_MILLISECONDS = 100;

    private const int MAX_RETRY_AFTER_SECONDS = 30;

    public function authorizationUrl(string $state): string
    {
        return self::AUTHORIZE_URL . '?' . http_build_query([
            'audience'      => 'api.atlassian.com',
            'client_id'     => config('services.atlassian.client_id'),
            'scope'         => self::SCOPE,
            'redirect_uri'  => config('services.atlassian.redirect'),
            'state'         => $state,
            'response_type' => 'code',
            'prompt'        => 'consent',
        ], encoding_type: PHP_QUERY_RFC3986);
    }

    /** @throws JiraConnectionFailed */
    public function exchangeCode(string $code): JiraTokens
    {
        $response = $this->send(self::TOKEN_URL, fn(PendingRequest $request) => $request->post(self::TOKEN_URL, [
            'grant_type'    => 'authorization_code',
            'client_id'     => config('services.atlassian.client_id'),
            'client_secret' => config('services.atlassian.client_secret'),
            'code'          => $code,
            'redirect_uri'  => config('services.atlassian.redirect'),
        ]), fn() => JiraConnectionFailed::authorizationFailed());

        return JiraTokens::fromResponse($response);
    }

    /** @throws JiraConnectionFailed */
    public function refreshTokens(string $refreshToken): JiraTokens
    {
        $response = $this->send(self::TOKEN_URL, fn(PendingRequest $request) => $request->post(self::TOKEN_URL, [
            'grant_type'    => 'refresh_token',
            'client_id'     => config('services.atlassian.client_id'),
            'client_secret' => config('services.atlassian.client_secret'),
            'refresh_token' => $refreshToken,
        ]), $this->revokedOrUnreachable(...));

        return JiraTokens::fromResponse($response);
    }

    /** @throws JiraConnectionFailed */
    public function findCloudId(string $accessToken, string $site): string
    {
        $response = $this->send(
            self::ACCESSIBLE_RESOURCES_URL,
            fn(PendingRequest $request) => $request->withToken($accessToken)->get(self::ACCESSIBLE_RESOURCES_URL),
            fn()                        => JiraConnectionFailed::authorizationFailed(),
        );

        foreach ($this->listOf($response->json()) as $resource) {
            if (is_string($resource['id'] ?? null) && is_string($resource['url'] ?? null) && JiraSite::host($resource['url']) === $site) {
                return $resource['id'];
            }
        }

        throw JiraConnectionFailed::siteNotAccessible($site);
    }

    /**
     * @return list<JiraProject>
     *
     * @throws JiraConnectionFailed
     */
    public function fetchProjects(string $cloudId, string $accessToken): array
    {
        $projects = [];
        $startAt  = 0;

        do {
            $response = $this->apiGet($cloudId, $accessToken, '/project/search', [
                'startAt'    => $startAt,
                'maxResults' => self::PROJECTS_PAGE_SIZE,
            ]);
            $values = $this->listOf($response->json('values'));

            foreach ($values as $project) {
                $projects[] = JiraProject::fromArray($project);
            }

            $startAt += count($values);
        } while ($values !== [] && $response->json('isLast') !== true);

        return $projects;
    }

    /**
     * @return array{storyPoints: list<string>, sprints: list<string>}
     *
     * @throws JiraConnectionFailed
     */
    public function fetchFieldIds(string $cloudId, string $accessToken): array
    {
        $fieldIds = ['storyPoints' => [], 'sprints' => []];

        foreach ($this->listOf($this->apiGet($cloudId, $accessToken, '/field')->json()) as $field) {
            if (!is_string($field['id'] ?? null)) {
                continue;
            }

            $schema = $field['schema']['custom'] ?? null;
            $name   = $field['name'] ?? null;

            if ($schema === self::STORY_POINTS_SCHEMA || $name === self::STORY_POINTS_NAME) {
                $fieldIds['storyPoints'][] = $field['id'];
            } elseif ($schema === self::SPRINT_SCHEMA || $name === self::SPRINT_NAME) {
                $fieldIds['sprints'][] = $field['id'];
            }
        }

        return $fieldIds;
    }

    /**
     * @param array{storyPoints: list<string>, sprints: list<string>} $fieldIds
     * @return list<JiraIssue>
     *
     * @throws JiraConnectionFailed
     */
    public function fetchIssues(string $cloudId, string $accessToken, string $projectId, array $fieldIds, CarbonInterface $completedSince): array
    {
        if (!ctype_digit($projectId)) {
            throw new InvalidArgumentException("Jira project id [{$projectId}] is not numeric.");
        }

        $issues        = [];
        $nextPageToken = null;

        do {
            $query = [
                'jql'        => "project = {$projectId} AND (statusCategory != Done OR statusCategoryChangedDate >= \"{$completedSince->toDateString()}\")",
                'fields'     => implode(',', ['summary', 'project', 'issuetype', 'status', 'statuscategorychangedate', 'parent', ...$fieldIds['storyPoints'], ...$fieldIds['sprints']]),
                'maxResults' => self::ISSUES_PAGE_SIZE,
            ];

            if (is_string($nextPageToken)) {
                $query['nextPageToken'] = $nextPageToken;
            }

            $response = $this->apiGet($cloudId, $accessToken, '/search/jql', $query);

            foreach ($this->listOf($response->json('issues')) as $issue) {
                $issues[] = JiraIssue::fromArray($issue, $fieldIds['storyPoints'], $fieldIds['sprints']);
            }

            $nextPageToken = $response->json('nextPageToken');
        } while (is_string($nextPageToken) && $response->json('isLast') !== true);

        return $issues;
    }

    /**
     * The sprint as Jira reports it now, read from one of its issues: an issue lists each sprint it belongs to with its live state.
     * Null when no issue is left in the sprint.
     *
     * @param array{storyPoints: list<string>, sprints: list<string>} $fieldIds
     *
     * @throws JiraConnectionFailed
     */
    public function fetchSprint(string $cloudId, string $accessToken, string $sprintId, array $fieldIds): ?JiraSprint
    {
        if (!ctype_digit($sprintId)) {
            throw new InvalidArgumentException("Jira sprint id [{$sprintId}] is not numeric.");
        }

        if ($fieldIds['sprints'] === []) {
            return null;
        }

        $response = $this->apiGet($cloudId, $accessToken, '/search/jql', [
            'jql'        => "sprint = {$sprintId}",
            'fields'     => implode(',', $fieldIds['sprints']),
            'maxResults' => 1,
        ]);

        foreach ($this->listOf($response->json('issues')) as $issue) {
            $fields = is_array($issue['fields'] ?? null) ? $issue['fields'] : [];

            foreach (JiraIssue::sprints($fields, $fieldIds['sprints']) as $sprint) {
                if ($sprint->id === $sprintId) {
                    return $sprint;
                }
            }
        }

        return null;
    }

    /**
     * @param array<int, string> $issueIds
     * @return list<string>
     *
     * @throws JiraConnectionFailed
     */
    public function fetchDoneIssueIds(string $cloudId, string $accessToken, array $issueIds): array
    {
        foreach ($issueIds as $issueId) {
            if (!ctype_digit($issueId)) {
                throw new InvalidArgumentException("Jira issue id [{$issueId}] is not numeric.");
            }
        }

        $doneIds = [];

        foreach (array_chunk($issueIds, self::ISSUES_PAGE_SIZE) as $chunk) {
            $nextPageToken = null;

            do {
                $query = [
                    'jql'        => 'id in (' . implode(',', $chunk) . ') AND statusCategory = Done',
                    'fields'     => 'id',
                    'maxResults' => self::ISSUES_PAGE_SIZE,
                ];

                if (is_string($nextPageToken)) {
                    $query['nextPageToken'] = $nextPageToken;
                }

                $response = $this->apiGet($cloudId, $accessToken, '/search/jql', $query);

                foreach ($this->listOf($response->json('issues')) as $issue) {
                    $doneIds[] = (string) $issue['id'];
                }

                $nextPageToken = $response->json('nextPageToken');
            } while (is_string($nextPageToken) && $response->json('isLast') !== true);
        }

        return $doneIds;
    }

    /**
     * @param array<string, int|string> $query
     *
     * @throws JiraConnectionFailed
     */
    private function apiGet(string $cloudId, string $accessToken, string $path, array $query = []): Response
    {
        $url = self::API_URL . rawurlencode($cloudId) . self::API_PATH . $path;

        return $this->send(
            $url,
            fn(PendingRequest $request) => $request->withToken($accessToken)->get($url, $query),
            $this->revokedOrUnreachable(...),
        );
    }

    /**
     * @param Closure(PendingRequest): Response $call
     * @param Closure(?Response): JiraConnectionFailed $failure
     *
     * @throws JiraConnectionFailed
     */
    private function send(string $url, Closure $call, Closure $failure): Response
    {
        try {
            $response = $call($this->request());
        } catch (ConnectionException) {
            $this->logFailure($url, null);

            throw $failure(null);
        }

        if ($response->failed()) {
            $this->logFailure($url, $response->status());

            throw $failure($response);
        }

        return $response;
    }

    private function revokedOrUnreachable(?Response $response): JiraConnectionFailed
    {
        $revoked = $response instanceof Response
            && ($response->unauthorized() || $response->forbidden() || $response->json('error') === 'invalid_grant');

        return $revoked ? JiraConnectionFailed::accessRevoked() : JiraConnectionFailed::unreachable();
    }

    private function logFailure(string $url, ?int $status): void
    {
        Log::warning('Atlassian request failed', [
            'organization_id' => tenant()?->getTenantKey(),
            'url'             => $url,
            'status'          => $status,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function listOf(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }

    private function request(): PendingRequest
    {
        return Http::timeout(self::TIMEOUT_SECONDS)
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->retry(
                self::RETRY_TIMES,
                $this->retryDelay(...),
                fn(Throwable $exception) => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException
                        && ($exception->response->serverError() || $exception->response->tooManyRequests())),
                throw: false,
            )
            ->acceptJson();
    }

    private function retryDelay(int $attempt, mixed $exception): int
    {
        if ($exception instanceof RequestException && $exception->response->tooManyRequests()) {
            $retryAfter = (int) $exception->response->header('Retry-After');

            return min(max($retryAfter, 1), self::MAX_RETRY_AFTER_SECONDS) * 1000;
        }

        return self::RETRY_SLEEP_MILLISECONDS;
    }
}
