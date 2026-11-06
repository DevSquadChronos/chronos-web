<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor;

use App\Services\TimeDoctor\Data\TimeDoctorAuthorization;
use App\Services\TimeDoctor\Data\TimeDoctorProject;
use App\Services\TimeDoctor\Data\TimeDoctorTask;
use App\Services\TimeDoctor\Data\TimeDoctorToken;
use App\Services\TimeDoctor\Data\TimeDoctorUser;
use App\Services\TimeDoctor\Data\TimeDoctorWorklogEntry;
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
use Illuminate\Support\Sleep;
use Throwable;

class TimeDoctorService
{
    private const int PAGE_SIZE = 200;

    private const int TIMEOUT_SECONDS = 30;

    private const int CONNECT_TIMEOUT_SECONDS = 5;

    private const int MAX_DELAY_SECONDS = 60;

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
     * Lazily yields one list of projects per page, archived ones included (`all=true`).
     *
     * @return LazyCollection<int, list<TimeDoctorProject>>
     *
     * @throws TimeDoctorException
     */
    public function projects(string $token, string $companyId): LazyCollection
    {
        return $this->paginate('/api/1.0/projects', $token, $companyId, ['all' => 'true'], TimeDoctorProject::fromArray(...));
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
            $page = 1;

            do {
                $response = $this->get($path, $token, [
                    'company' => $companyId,
                    'page'    => $page,
                    'limit'   => self::PAGE_SIZE,
                    ...$extraQuery,
                ]);

                $dtos = $this->mapRows($response->json('data'), $map);

                yield $dtos;

                $page++;
            } while (count($dtos) >= self::PAGE_SIZE);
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
     * Sends with bounded retries on 429, 5xx and connection failures. Returns any other response
     * untouched (including 4xx) for the caller to interpret. A Retry-After longer than
     * MAX_DELAY_SECONDS is not slept through: it throws at once with the full wait so the queue
     * job can release itself. Connection exceptions are not chained, because their message holds
     * the request URL and with it the `token` query parameter.
     *
     * @param Closure(PendingRequest): Response $call
     * @param (Closure(Response): bool)|null $isNonRetryable
     *
     * @throws TimeDoctorRetryableException
     */
    private function send(string $path, Closure $call, ?Closure $isNonRetryable = null): Response
    {
        $maxAttempts = max(1, (int) config('services.time_doctor.max_attempts', 5));

        for ($attempt = 1; ; $attempt++) {
            $status = null;
            $delay  = $this->backoff($attempt);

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

            Log::warning('Time Doctor request failed', ['path' => $path, 'status' => $status, 'attempt' => $attempt]);

            if ($attempt >= $maxAttempts || $delay > self::MAX_DELAY_SECONDS) {
                throw TimeDoctorRetryableException::exhausted($status, $delay);
            }

            Sleep::for($delay)->seconds();
        }
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl((string) config('services.time_doctor.base_url'))
            ->timeout(self::TIMEOUT_SECONDS)
            ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->acceptJson()
            ->asJson();
    }

    private function backoff(int $attempt): int
    {
        return min(1 << min($attempt - 1, 6), self::MAX_DELAY_SECONDS);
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
