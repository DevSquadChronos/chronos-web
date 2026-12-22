<?php

declare(strict_types = 1);

use App\Services\TimeDoctor\Exceptions\TimeDoctorException;
use App\Services\TimeDoctor\Exceptions\TimeDoctorLoginLockedException;
use App\Services\TimeDoctor\Facades\TimeDoctor;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('logs in and returns the token with a UTC expiry', function (): void {
    Http::fake(['td.test/api/1.0/login' => Http::response(['data' => ['token' => 'tok-1', 'expiresAt' => '2026-12-01T10:00:00+02:00']])]);

    $token = TimeDoctor::auth()->login('a@b.com', 'secret');

    expect($token->token)->toBe('tok-1')
        ->and($token->expiresAt?->toIso8601ZuluString())->toBe('2026-12-01T08:00:00Z');

    Http::assertSent(fn(Request $r) => $r->method() === 'POST'
        && $r['email'] === 'a@b.com'
        && $r['password'] === 'secret');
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

    $auth = TimeDoctor::auth()->authorization('tok');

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

it('reports a locked login even when it comes as a rate limit', function (): void {
    Http::fake(['td.test/api/1.0/login' => Http::response(['error' => 'tooManyFailedLogin'], 429)]);

    expect(fn() => TimeDoctor::auth()->login('a@b.com', 'secret'))->toThrow(TimeDoctorLoginLockedException::class);
});

it('refuses a login answer without a token', function (array $body): void {
    Http::fake(['td.test/api/1.0/login' => Http::response($body)]);

    expect(fn() => TimeDoctor::auth()->login('a@b.com', 'secret'))
        ->toThrow(TimeDoctorException::class, 'Time Doctor returned an unexpected response.');
})->with([
    'no data'     => [[]],
    'empty token' => [['data' => ['token' => '', 'expiresAt' => '2026-12-01T10:00:00Z']]],
]);

it('refuses an authorization answer in another shape', function (array $body): void {
    Http::fake(['td.test/api/1.0/authorization*' => Http::response($body)]);

    expect(fn() => TimeDoctor::auth()->authorization('tok'))
        ->toThrow(TimeDoctorException::class, 'Time Doctor returned an unexpected response.');
})->with([
    'no data'                   => [[]],
    'companies is not a list'   => [['data' => ['id' => 'me', 'companies' => 'Acme']]],
    'a company is not a record' => [['data' => ['id' => 'me', 'companies' => ['Acme']]]],
    'no user id'                => [['data' => ['companies' => []]]],
]);
