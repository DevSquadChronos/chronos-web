<?php

declare(strict_types = 1);

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class JiraApi
{
    private const string SCHEME = 'https';

    private const string API_PATH = '/rest/api/3';

    private const string AGILE_API_PATH = '/rest/agile/1.0';

    private const int TIMEOUT_SECONDS = 10;

    private const int CONNECT_TIMEOUT_SECONDS = 5;

    private const int RETRY_TIMES = 3;

    private const int RETRY_SLEEP_MILLISECONDS = 100;

    public static function request(): PendingRequest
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

    public static function basicAuth(string $email, string $apiToken): PendingRequest
    {
        return self::request()->withBasicAuth($email, $apiToken);
    }

    public static function siteUrl(string $site): string
    {
        return self::SCHEME . '://' . self::siteHost($site);
    }

    public static function projectUrl(string $site, string $projectKey): string
    {
        return self::siteUrl($site) . self::API_PATH . '/project/' . rawurlencode($projectKey);
    }

    public static function boardsUrl(string $site, string $projectKey): string
    {
        return self::siteUrl(self::siteHost($site)) . self::AGILE_API_PATH
            . '/board?projectKeyOrId=' . rawurlencode($projectKey);
    }

    public static function activeSprintsUrl(string $site, string $boardId): string
    {
        return self::siteUrl(self::siteHost($site)) . self::AGILE_API_PATH
            . '/board/' . rawurlencode($boardId) . '/sprint?state=active';
    }

    public static function sprintIssuesUrl(string $site, string $sprintId, int $startAt): string
    {
        return self::siteUrl(self::siteHost($site)) . self::AGILE_API_PATH
            . '/sprint/' . rawurlencode($sprintId)
            . '/issue?startAt=' . $startAt . '&maxResults=50&fields=summary,description,assignee';
    }

    public static function siteHost(string $site): string
    {
        return Str::of($site)
            ->trim()
            ->replaceMatches('#^https?://#i', '')
            ->rtrim('/')
            ->lower()
            ->toString();
    }
}
