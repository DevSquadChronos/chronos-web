<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor;

use App\Services\TimeDoctor\DTO\TimeDoctorAuthorization;
use App\Services\TimeDoctor\DTO\TimeDoctorProject;
use App\Services\TimeDoctor\DTO\TimeDoctorTask;
use App\Services\TimeDoctor\DTO\TimeDoctorToken;
use App\Services\TimeDoctor\DTO\TimeDoctorUser;
use App\Services\TimeDoctor\DTO\TimeDoctorWorklogEntry;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorInvalidCredentialsException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorLoginLockedException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRetryableException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorTokenExpiredException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorTwoFactorRequiredException;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\LazyCollection;
use Throwable;

class TimeDoctorService
{
    private const int PAGE_SIZE = 200;

    private const int TIMEOUT_SECONDS = 30;

    private const int CONNECT_TIMEOUT_SECONDS = 5;

    private const int DEFAULT_RETRY_AFTER_SECONDS = 30;

    private const string ERROR_TOTP_NEEDED = 'totpNeeded';

    private const string ERROR_TOO_MANY_FAILED_LOGIN = 'tooManyFailedLogin';

    /**
     * @throws TimeDoctorTwoFactorRequiredException
     * @throws TimeDoctorLoginLockedException
     * @throws TimeDoctorInvalidCredentialsException
     * @throws TimeDoctorRetryableException
     * @throws TimeDoctorException
     */
    public function login(string $email, string $password): TimeDoctorToken
    {
        $path = '/api/1.0/login';

        $response = $this->send(
            $path,
            fn(PendingRequest $request) => $request->post($path, [
                'email'       => $email,
                'password'    => $password,
                'permissions' => 'read',
            ]),
            fn(Response $response) => $this->errorCode($response) === self::ERROR_TOO_MANY_FAILED_LOGIN,
        );

        match ($this->errorCode($response)) {
            self::ERROR_TOTP_NEEDED           => throw TimeDoctorTwoFactorRequiredException::make($response->status()),
            self::ERROR_TOO_MANY_FAILED_LOGIN => throw TimeDoctorLoginLockedException::make($response->status()),
            default                           => null,
        };

        if ($response->failed()) {
            throw TimeDoctorInvalidCredentialsException::make($response->status());
        }

        return TimeDoctorToken::fromResponse($response);
    }

    /**
     * @throws TimeDoctorTokenExpiredException
     * @throws TimeDoctorRetryableException
     * @throws TimeDoctorException
     */
    public function authorization(string $token): TimeDoctorAuthorization
    {
        return TimeDoctorAuthorization::fromResponse($this->get('/api/1.0/authorization', $token));
    }

    /**
     * Lazily yields one list of users per page; a request happens only when a page is pulled.
     *
     * @return LazyCollection<int, list<TimeDoctorUser>>
     *
     * @throws TimeDoctorException
     */
    public function users(string $token, string $companyId): LazyCollection
    {
        return $this->paginate('/api/1.0/users', $token, $companyId, [], TimeDoctorUser::fromArray(...));
    }

    /**
     * Lazily yields one list of projects per page: the active ones first, then the archived ones. Time Doctor
     * never returns archived projects in the default listing (`all=true` does not change that), they only
     * come back with `deleted=true`, so they need a pass of their own.
     *
     * @return LazyCollection<int, list<TimeDoctorProject>>
     *
     * @throws TimeDoctorException
     */
    public function projects(string $token, string $companyId): LazyCollection
    {
        return LazyCollection::make(function () use ($token, $companyId) {
            foreach ([['all' => 'true'], ['deleted' => 'true']] as $extraQuery) {
                foreach ($this->paginate('/api/1.0/projects', $token, $companyId, $extraQuery, TimeDoctorProject::fromArray(...)) as $page) {
                    yield $page;
                }
            }
        });
    }

    /**
     * Lazily yields one list of tasks per page.
     *
     * @return LazyCollection<int, list<TimeDoctorTask>>
     *
     * @throws TimeDoctorException
     */
    public function tasks(string $token, string $companyId): LazyCollection
    {
        return $this->paginate('/api/1.0/tasks', $token, $companyId, [], TimeDoctorTask::fromArray(...));
    }

    /**
     * Single, unpaginated request; rows live in `data[0]`. Check `isRunning()` on each entry.
     *
     * @return list<TimeDoctorWorklogEntry>
     *
     * @throws TimeDoctorException
     */
    public function worklog(string $token, string $companyId, string $userId, CarbonInterface $from, CarbonInterface $to): array
    {
        $response = $this->get('/api/1.0/activity/worklog', $token, [
            'company'            => $companyId,
            'user'               => $userId,
            'from'               => $this->formatDate($from),
            'to'                 => $this->formatDate($to),
            'task-project-names' => 'true',
        ]);

        return $this->mapRows($response->json('data.0'), TimeDoctorWorklogEntry::fromArray(...));
    }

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
    private function paginate(string $path, string $token, string $companyId, array $extraQuery, Closure $map): LazyCollection
    {
        return LazyCollection::make(function () use ($path, $token, $companyId, $extraQuery, $map) {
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
            } while ($offset !== null);
        });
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

    /**
     * @template TDto
     *
     * @param Closure(array<string, mixed>): TDto $map
     *
     * @return list<TDto>
     *
     * @throws TimeDoctorException
     */
    private function mapRows(mixed $rows, Closure $map): array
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
    private function get(string $path, string $token, array $query = []): Response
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
    private function send(string $path, Closure $call, ?Closure $isNonRetryable = null): Response
    {
        $status = null;
        $delay  = self::DEFAULT_RETRY_AFTER_SECONDS;

        try {
            $response = $call($this->request());
        } catch (ConnectionException) {
            $response = null;
        }

        if ($response !== null) {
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

    private function errorCode(Response $response): ?string
    {
        foreach (['error', 'message'] as $key) {
            $value = $response->json($key);

            if (is_string($value)) {
                return $value;
            }
        }

        return null;
    }

    private function formatDate(CarbonInterface $date): string
    {
        return CarbonImmutable::instance($date)->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
