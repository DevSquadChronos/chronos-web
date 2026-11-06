<?php

declare(strict_types = 1);

use App\Services\TimeDoctor\Data\TimeDoctorProject;
use App\Services\TimeDoctor\Data\TimeDoctorTask;
use App\Services\TimeDoctor\Data\TimeDoctorUser;
use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorInvalidCredentialsException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorLoginLockedException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorRetryableException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorTokenExpiredException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorTwoFactorRequiredException;
use App\Services\TimeDoctor\TimeDoctorService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    config([
        'services.time_doctor.base_url'     => 'https://td.test',
        'services.time_doctor.max_attempts' => 5,
    ]);

    Http::preventStrayRequests();
    Sleep::fake();
});

/** @return list<array<string, mixed>> */
function tdUsers(int $count, int $offset = 0): array
{
    return array_map(
        fn(int $i) => ['id' => "u{$i}", 'email' => "u{$i}@example.com", 'name' => "User {$i}", 'active' => true, 'deletedAt' => null],
        range($offset + 1, $offset + $count),
    );
}

function tdService(): TimeDoctorService
{
    return new TimeDoctorService();
}

it('logs in and returns the token with a UTC expiry', function (): void {
    Http::fake(['td.test/api/1.0/login' => Http::response(['data' => ['token' => 'tok-1', 'expiresAt' => '2026-12-01T10:00:00+02:00']])]);

    $token = tdService()->login('a@b.com', 'secret');

    expect($token->token)->toBe('tok-1')
        ->and($token->expiresAt?->toIso8601ZuluString())->toBe('2026-12-01T08:00:00Z');

    Http::assertSent(fn(Request $r) => $r->method() === 'POST'
        && $r['email'] === 'a@b.com'
        && $r['password'] === 'secret');
});

it('throws when two-factor is needed', function (): void {
    Http::fake(['*' => Http::response(['error' => 'totpNeeded'], 401)]);

    expect(fn() => tdService()->login('a@b.com', 'secret'))
        ->toThrow(TimeDoctorTwoFactorRequiredException::class, 'Two-factor authentication is not supported');
});

it('throws locked without retrying on too many failed logins', function (): void {
    Http::fake(['*' => Http::response(['message' => 'tooManyFailedLogin'], 429)]);

    expect(fn() => tdService()->login('a@b.com', 'secret'))->toThrow(TimeDoctorLoginLockedException::class);

    Http::assertSentCount(1);
    Sleep::assertNeverSlept();
});

it('throws invalid credentials on wrong password', function (): void {
    Http::fake(['*' => Http::response(['error' => 'invalidCredentials'], 401)]);

    expect(fn() => tdService()->login('a@b.com', 'nope'))->toThrow(TimeDoctorInvalidCredentialsException::class);

    Http::assertSentCount(1);
});

it('parses authorization companies and admin roles', function (): void {
    Http::fake(['td.test/api/1.0/authorization*' => Http::response(['data' => [
        'id'        => 'me', 'email' => 'me@x.com', 'name' => 'Me',
        'companies' => [
            ['id' => 'c1', 'name' => 'One', 'role' => 'owner', 'timezone' => 'Europe/Lisbon'],
            ['id' => 'c2', 'name' => 'Two', 'role' => 'admin', 'timezone' => 'UTC'],
            ['id' => 'c3', 'name' => 'Three', 'role' => 'user', 'timezone' => null],
            ['id' => 'c4', 'name' => 'Four', 'userRole' => 'manager'],
        ],
    ]])]);

    $auth = tdService()->authorization('tok');

    expect($auth->userId)->toBe('me')
        ->and($auth->email)->toBe('me@x.com')
        ->and($auth->companies)->toHaveCount(4)
        ->and($auth->companies[0]->timezone)->toBe('Europe/Lisbon')
        ->and($auth->companies[3]->role)->toBe('manager')
        ->and($auth->isAdminOf('c1'))->toBeTrue()
        ->and($auth->isAdminOf('c2'))->toBeTrue()
        ->and($auth->isAdminOf('c3'))->toBeFalse()
        ->and($auth->isAdminOf('c4'))->toBeFalse()
        ->and($auth->isAdminOf('missing'))->toBeFalse();

    Http::assertSent(fn(Request $r) => $r['token'] === 'tok');
});

it('paginates users across three pages lazily', function (): void {
    Http::fake([
        'td.test/api/1.0/users*' => Http::sequence()
            ->push(['data' => tdUsers(200)])
            ->push(['data' => tdUsers(200, 200)])
            ->push(['data' => tdUsers(5, 400)]),
    ]);

    $pages = tdService()->users('tok', 'c1');

    Http::assertNothingSent();

    $sizes = $pages->map(fn(array $page) => count($page))->all();

    expect($sizes)->toBe([200, 200, 5]);

    Http::assertSentCount(3);

    foreach ([1, 2, 3] as $page) {
        Http::assertSent(fn(Request $r) => (int) ($r->data()['page'] ?? 0) === $page
            && (int) $r['limit'] === 200
            && $r['company'] === 'c1'
            && $r['token'] === 'tok');
    }
});

it('maps user fields', function (): void {
    Http::fake(['td.test/api/1.0/users*' => Http::sequence()
        ->push(['data' => [['id' => 7, 'name' => ' Ann ', 'active' => false, 'deletedAt' => '2026-01-02T03:04:05Z']]])]);

    $users = tdService()->users('tok', 'c1')->first();

    expect($users[0])->toBeInstanceOf(TimeDoctorUser::class)
        ->and($users[0]->id)->toBe('7')
        ->and($users[0]->email)->toBeNull()
        ->and($users[0]->name)->toBe(' Ann ')
        ->and($users[0]->active)->toBeFalse()
        ->and($users[0]->deletedAt?->toIso8601ZuluString())->toBe('2026-01-02T03:04:05Z');
});

it('stops after an empty first page', function (): void {
    Http::fake(['td.test/api/1.0/users*' => Http::response(['data' => []])]);

    expect(tdService()->users('tok', 'c1')->all())->toBe([[]]);
});

it('sends all=true on every project page and maps archived', function (): void {
    $rows = fn(int $n, int $offset) => array_map(
        fn(int $i) => ['id' => "p{$i}", 'name' => "P{$i}", 'slug' => 'Slug-' . $i, 'archived' => $i % 2 === 0],
        range($offset + 1, $offset + $n),
    );

    Http::fake(['td.test/api/1.0/projects*' => Http::sequence()
        ->push(['data' => $rows(200, 0)])
        ->push(['data' => $rows(2, 200)])]);

    $pages = tdService()->projects('tok', 'c1')->all();

    expect($pages)->toHaveCount(2)
        ->and($pages[0][0])->toBeInstanceOf(TimeDoctorProject::class)
        ->and($pages[0][0]->archived)->toBeFalse()
        ->and($pages[0][1]->archived)->toBeTrue()
        ->and($pages[0][0]->slug)->toBe('Slug-1');

    Http::assertSentCount(2);
    Http::assertSent(fn(Request $r) => $r['all'] === 'true');
});

it('maps task fields', function (): void {
    Http::fake(['td.test/api/1.0/tasks*' => Http::response(['data' => [
        ['id' => 't1', 'name' => '[Dev] Login page', 'status' => 'Active', 'active' => true, 'project' => ['id' => 'p1'], 'deletedAt' => null, 'modifiedAt' => '2026-05-06T07:08:09Z'],
        ['id' => 't2', 'name' => 'Loose', 'status' => null, 'active' => false, 'deletedAt' => '2026-02-03T00:00:00Z'],
    ]])]);

    $tasks = tdService()->tasks('tok', 'c1')->first();

    expect($tasks[0])->toBeInstanceOf(TimeDoctorTask::class)
        ->and($tasks[0]->projectId)->toBe('p1')
        ->and($tasks[0]->name)->toBe('[Dev] Login page')
        ->and($tasks[0]->status)->toBe('Active')
        ->and($tasks[0]->modifiedAt?->toIso8601ZuluString())->toBe('2026-05-06T07:08:09Z')
        ->and($tasks[1]->projectId)->toBeNull()
        ->and($tasks[1]->active)->toBeFalse()
        ->and($tasks[1]->deletedAt?->toIso8601ZuluString())->toBe('2026-02-03T00:00:00Z');
});

it('throws on a row without a name', function (): void {
    Http::fake(['*' => Http::response(['data' => [['id' => 'p1']]])]);

    expect(fn() => tdService()->projects('tok', 'c1')->all())->toThrow(TimeDoctorException::class);
});

it('parses worklog rows from data[0] keeping names exactly', function (): void {
    Http::fake(['td.test/api/1.0/activity/worklog*' => Http::response(['data' => [[
        ['start' => '2026-03-04T09:00:00', 'time' => 1800, 'mode' => 'computer', 'userId' => 'u1', 'taskId' => 't1', 'projectId' => 'p1', 'taskName' => '[Dev] Login page', 'projectName' => ' Marketing Site ', 'reason' => null],
        ['start' => '2026-03-04T10:00:00+01:00', 'mode' => 'manual', 'userId' => 'u1', 'reason' => 'Meeting'],
    ]]])]);

    $entries = tdService()->worklog('tok', 'c1', 'u1', CarbonImmutable::parse('2026-03-04T00:00:00+01:00'), CarbonImmutable::parse('2026-03-05T00:00:00Z'));

    expect($entries)->toHaveCount(2)
        ->and($entries[0]->start->toIso8601ZuluString())->toBe('2026-03-04T09:00:00Z')
        ->and($entries[0]->time)->toBe(1800)
        ->and($entries[0]->mode)->toBe('computer')
        ->and($entries[0]->taskName)->toBe('[Dev] Login page')
        ->and($entries[0]->projectName)->toBe(' Marketing Site ')
        ->and($entries[0]->isRunning())->toBeFalse()
        ->and($entries[1]->start->toIso8601ZuluString())->toBe('2026-03-04T09:00:00Z')
        ->and($entries[1]->taskId)->toBeNull()
        ->and($entries[1]->reason)->toBe('Meeting')
        ->and($entries[1]->isRunning())->toBeTrue();

    Http::assertSentCount(1);
    Http::assertSent(fn(Request $r) => $r['task-project-names'] === 'true'
        && $r['user'] === 'u1'
        && $r['company'] === 'c1'
        && $r['from'] === '2026-03-03T23:00:00Z'
        && $r['to'] === '2026-03-05T00:00:00Z');
});

it('treats zero time as running and an empty worklog as empty', function (): void {
    Http::fake(['*' => Http::sequence()
        ->push(['data' => [[['start' => '2026-03-04T09:00:00Z', 'time' => 0, 'mode' => 'computer', 'userId' => 'u1']]]])
        ->push(['data' => []])]);

    $from = CarbonImmutable::parse('2026-03-04');

    expect(tdService()->worklog('tok', 'c1', 'u1', $from, $from)[0]->isRunning())->toBeTrue()
        ->and(tdService()->worklog('tok', 'c1', 'u1', $from, $from))->toBe([]);
});

it('retries a 429 honouring Retry-After', function (): void {
    Http::fake(['*' => Http::sequence()
        ->push('', 429, ['Retry-After' => '7'])
        ->push(['data' => tdUsers(1)])]);

    expect(tdService()->users('tok', 'c1')->first())->toHaveCount(1);

    Http::assertSentCount(2);
    Sleep::assertSequence([Sleep::for(7)->seconds()]);
});

it('retries a 429 with exponential backoff when no Retry-After', function (): void {
    Http::fake(['*' => Http::sequence()
        ->push('', 429)
        ->push('', 429)
        ->push(['data' => tdUsers(1)])]);

    expect(tdService()->users('tok', 'c1')->first())->toHaveCount(1);

    Sleep::assertSequence([Sleep::for(1)->seconds(), Sleep::for(2)->seconds()]);
});

it('throws a retryable exception when 429 never stops', function (): void {
    Http::fake(['*' => Http::response('', 429, ['Retry-After' => '12'])]);

    $caught = null;

    try {
        tdService()->users('tok', 'c1')->all();
    } catch (TimeDoctorRetryableException $e) {
        $caught = $e;
    }

    expect($caught)->toBeInstanceOf(TimeDoctorRetryableException::class)
        ->and($caught?->retryAfter)->toBe(12)
        ->and($caught?->status)->toBe(429);

    Http::assertSentCount(5);
    Sleep::assertSleptTimes(4);
});

it('retries 5xx responses', function (): void {
    Http::fake(['*' => Http::sequence()
        ->push('', 503)
        ->push('', 500)
        ->push(['data' => tdUsers(1)])]);

    expect(tdService()->users('tok', 'c1')->first())->toHaveCount(1);

    Http::assertSentCount(3);
});

it('retries connection failures then reports retryable', function (): void {
    $attempts = 0;

    Http::fake(['*' => function () use (&$attempts): never {
        $attempts++;

        throw new ConnectionException('boom');
    }]);

    expect(fn() => tdService()->users('tok', 'c1')->all())->toThrow(TimeDoctorRetryableException::class);

    expect($attempts)->toBe(5);
});

it('does not leak the token through a connection failure', function (): void {
    Http::fake(['*' => function (): never {
        throw new ConnectionException('cURL error 28: timed out for https://td.test/api/1.0/users?token=secret-token');
    }]);

    $caught = null;

    try {
        tdService()->users('secret-token', 'c1')->all();
    } catch (TimeDoctorRetryableException $e) {
        $caught = $e;
    }

    expect($caught)->toBeInstanceOf(TimeDoctorRetryableException::class)
        ->and($caught?->getPrevious())->toBeNull()
        ->and($caught?->getMessage())->not->toContain('secret-token');
});

it('throws at once with the full wait when Retry-After exceeds the sleep cap', function (): void {
    Http::fake(['*' => Http::response('', 429, ['Retry-After' => '3600'])]);

    $caught = null;

    try {
        tdService()->users('tok', 'c1')->all();
    } catch (TimeDoctorRetryableException $e) {
        $caught = $e;
    }

    expect($caught?->retryAfter)->toBe(3600);

    Http::assertSentCount(1);
    Sleep::assertNeverSlept();
});

it('throws token expired on 401 without retrying', function (): void {
    Http::fake(['*' => Http::response('', 401)]);

    expect(fn() => tdService()->authorization('tok'))->toThrow(TimeDoctorTokenExpiredException::class);

    Http::assertSentCount(1);
    Sleep::assertNeverSlept();
});

it('throws a plain exception on other 4xx without retrying', function (int $status): void {
    Http::fake(['*' => Http::response('', $status)]);

    $caught = null;

    try {
        tdService()->authorization('tok');
    } catch (TimeDoctorException $e) {
        $caught = $e;
    }

    expect($caught)->toBeInstanceOf(TimeDoctorException::class)
        ->and($caught)->not->toBeInstanceOf(TimeDoctorRetryableException::class)
        ->and($caught)->not->toBeInstanceOf(TimeDoctorTokenExpiredException::class)
        ->and($caught?->status)->toBe($status);

    Http::assertSentCount(1);
    Sleep::assertNeverSlept();
})->with([400, 403, 404, 422]);

it('never leaks the token into logged context', function (): void {
    $logged = [];

    Log::listen(function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message . json_encode($event->context);
    });

    Http::fake(['*' => Http::response('', 500)]);

    try {
        tdService()->authorization('secret-token');
    } catch (TimeDoctorRetryableException) {
    }

    expect($logged)->not->toBeEmpty()
        ->and(implode('', $logged))->not->toContain('secret-token');
});
