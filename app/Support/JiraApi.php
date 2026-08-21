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
    /**
     * Every Jira call shares the same short timeouts and backoff. Only
     * connection failures and 5xx are retried — a 401 or 403 will not resolve
     * itself, and retrying it just delays the error the user needs to see.
     */
    public static function request(): PendingRequest
    {
        return Http::timeout(10)
            ->connectTimeout(5)
            ->retry(3, 100, fn(Throwable $exception) => $exception instanceof ConnectionException
                || ($exception instanceof RequestException && $exception->response->serverError()), throw: false)
            ->acceptJson();
    }

    public static function basicAuth(string $email, string $apiToken): PendingRequest
    {
        return self::request()->withBasicAuth($email, $apiToken);
    }

    /** Accepts `acme.atlassian.net` as readily as `https://acme.atlassian.net/`. */
    public static function siteUrl(string $site): string
    {
        return 'https://' . self::siteHost($site);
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
