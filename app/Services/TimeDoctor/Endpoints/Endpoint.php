<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Endpoints;

use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRetryableException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorTokenExpiredException;
use Carbon\CarbonImmutable;
use Closure;
use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\LazyCollection;
use Throwable;

/**
 * Shared HTTP plumbing for every Time Doctor endpoint group: request setup, retry signalling,
 * token-authenticated GETs and offset pagination.
 */
abstract class Endpoint
{
    private const int PAGE_SIZE = 200;

    private const int TIMEOUT_SECONDS = 30;

    private const int CONNECT_TIMEOUT_SECONDS = 5;

    private const int DEFAULT_RETRY_AFTER_SECONDS = 30;

    /**
     * Time Doctor's `page` parameter is a zero-based row offset, not a page number: `page=1` starts at the
     * second row. The response's `paging.next` is the offset of the following slice, or null on the last one.
     * Without a `paging` block (not seen in practice) a full page is taken to mean there is more.
     *
     * @template TDto
     *
     * @param array<string, string> $extraQuery
     * @param Closure(array<string, mixed>): TDto $map
     *
     * @return LazyCollection<int, list<TDto>>
     */
    protected function paginate(string $path, string $token, string $companyId, array $extraQuery, Closure $map): LazyCollection
    {
        return LazyCollection::make(function () use ($path, $token, $companyId, $extraQuery, $map): Generator {
            $offset = 0;

            do {
                $response = $this->get($path, $token, [
                    'company' => $companyId,
                    'page'    => $offset,
                    'limit'   => self::PAGE_SIZE,
                    ...$extraQuery,
                ]);

                $dtos = $this->mapRows($response->json('data'), $map);

                yield $dtos;

                $offset = $this->nextOffset($response, $offset, count($dtos));
            } while (!is_null($offset));
        });
    }

    /**
     * @template TDto
     *
     * @param Closure(array<string, mixed>): TDto $map
     *
     * @return list<TDto>
     *
     * @throws TimeDoctorException
     */
    protected function mapRows(mixed $rows, Closure $map): array
    {
        $rows ??= [];

        if (!is_array($rows)) {
            throw TimeDoctorException::unexpectedResponse();
        }

        return array_values(array_map(
            fn(mixed $row) => is_array($row) ? $map($row) : throw TimeDoctorException::unexpectedResponse(),
            $rows,
        ));
    }

    /**
     * @param array<string, scalar> $query
     *
     * @throws TimeDoctorTokenExpiredException
     * @throws TimeDoctorRetryableException
     * @throws TimeDoctorException
     */
    protected function get(string $path, string $token, array $query = []): Response
    {
        $response = $this->send(
            $path,
            fn(PendingRequest $request) => $request->get($path, [...$query, 'token' => $token]),
        );

        if ($response->status() === 401) {
            throw TimeDoctorTokenExpiredException::make();
        }

        if ($response->failed()) {
            throw TimeDoctorException::requestFailed($response->status());
        }

        return $response;
    }

    /**
     * Sends once. A 429, a 5xx or a connection failure throws a retryable exception carrying how long
     * to wait (the Retry-After header, else a default), so the queue job releases itself instead of
     * this service sleeping. Any other response is returned untouched (including 4xx) for the caller
     * to interpret. Connection exceptions are not chained, because their message holds the request
     * URL and with it the `token` query parameter.
     *
     * @param Closure(PendingRequest): Response $call
     * @param (Closure(Response): bool)|null $isNonRetryable
     *
     * @throws TimeDoctorRetryableException
     */
    protected function send(string $path, Closure $call, ?Closure $isNonRetryable = null): Response
    {
        $status = null;
        $delay  = self::DEFAULT_RETRY_AFTER_SECONDS;

        try {
            $response = $call($this->request());
        } catch (ConnectionException) {
            $response = null;
        }

        if (!is_null($response)) {
            $status = $response->status();

            if ($status !== 429 && $status < 500) {
                return $response;
            }

            if ($isNonRetryable instanceof Closure && $isNonRetryable($response)) {
                return $response;
            }

            $delay = $this->retryAfter($response) ?? $delay;
        }

        Log::warning('Time Doctor request failed', ['path' => $path, 'status' => $status]);

        throw TimeDoctorRetryableException::unavailable($status, $delay);
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl((string) config('services.time_doctor.base_url'))
            ->timeout(self::TIMEOUT_SECONDS)
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->acceptJson()
            ->asJson();
    }

    private function nextOffset(Response $response, int $offset, int $rowCount): ?int
    {
        if ($rowCount === 0) {
            return null;
        }

        if (is_array($response->json('paging'))) {
            $next = $response->json('paging.next');

            return is_int($next) && $next > $offset ? $next : null;
        }

        return $rowCount >= self::PAGE_SIZE ? $offset + $rowCount : null;
    }

    private function retryAfter(Response $response): ?int
    {
        $header = trim($response->header('Retry-After'));

        if ($header === '') {
            return null;
        }

        if (ctype_digit($header)) {
            $seconds = (int) $header;
        } else {
            try {
                $seconds = (int) ceil(CarbonImmutable::now()->diffInSeconds(CarbonImmutable::parse($header), false));
            } catch (Throwable) {
                return null;
            }
        }

        return max(1, $seconds);
    }
}
