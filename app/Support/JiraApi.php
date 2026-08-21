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
    public static function request(): PendingRequest
    {
        return Http::timeout((int) config('jira.timeout'))
            ->connectTimeout((int) config('jira.connect_timeout'))
            ->retry(
                (int) config('jira.retry_times'),
                (int) config('jira.retry_sleep_milliseconds'),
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
        return config('jira.scheme') . '://' . self::siteHost($site);
    }

    public static function projectUrl(string $site, string $projectKey): string
    {
        return self::siteUrl($site) . config('jira.api_path') . '/project/' . rawurlencode($projectKey);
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
