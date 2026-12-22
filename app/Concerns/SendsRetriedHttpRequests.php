<?php

declare(strict_types = 1);

namespace App\Concerns;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sends third-party API requests with shared timeouts and retries: connection
 * errors, server errors and 429s retry up to three times, 429s waiting for the
 * provider's Retry-After (capped) and everything else 100 ms. A request that still
 * fails is logged through logFailure() and thrown as the caller's failure. A copy from
 * failingFast() serves requests a person waits on: shorter timeouts, one retry and no
 * wait for a 429.
 */
trait SendsRetriedHttpRequests
{
    private const int TIMEOUT_SECONDS = 10;

    private const int CONNECT_TIMEOUT_SECONDS = 5;

    private const int RETRY_TIMES = 3;

    private const int RETRY_SLEEP_MILLISECONDS = 100;

    private const int MAX_RETRY_AFTER_SECONDS = 30;

    private const int FAIL_FAST_TIMEOUT_SECONDS = 3;

    private const int FAIL_FAST_CONNECT_TIMEOUT_SECONDS = 2;

    private const int FAIL_FAST_RETRY_TIMES = 2;

    private bool $failFast = false;

    /** Logs a request that failed for good; $status is null when the connection failed. */
    abstract protected function logFailure(string $url, ?int $status): void;

    public function failingFast(): static
    {
        $service           = clone $this;
        $service->failFast = true;

        return $service;
    }

    /**
     * @template TFailure of Throwable
     *
     * @param Closure(PendingRequest): Response $call
     * @param Closure(?Response): TFailure      $failure
     * @param list<int>                         $expectedFailureStatuses failed statuses returned to the caller instead of thrown
     *
     * @throws TFailure
     */
    private function send(string $url, Closure $call, Closure $failure, array $expectedFailureStatuses = []): Response
    {
        try {
            $response = $call($this->request());
        } catch (ConnectionException) {
            $this->logFailure($url, null);

            throw $failure(null);
        }

        if ($response->failed() && !in_array($response->status(), $expectedFailureStatuses, true)) {
            $this->logFailure($url, $response->status());

            throw $failure($response);
        }

        return $response;
    }

    private function request(): PendingRequest
    {
        return Http::timeout($this->failFast ? self::FAIL_FAST_TIMEOUT_SECONDS : self::TIMEOUT_SECONDS)
            ->connectTimeout($this->failFast ? self::FAIL_FAST_CONNECT_TIMEOUT_SECONDS : self::CONNECT_TIMEOUT_SECONDS)
            ->retry(
                $this->failFast ? self::FAIL_FAST_RETRY_TIMES : self::RETRY_TIMES,
                $this->retryDelay(...),
                fn(Throwable $exception): bool => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException
                        && ($exception->response->serverError() || (!$this->failFast && $exception->response->tooManyRequests()))),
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
