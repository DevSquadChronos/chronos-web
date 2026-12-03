<?php

declare(strict_types = 1);

use App\Models\TimeDoctorConnection;
use App\Services\TimeDoctor\Actions\Connection\EnsureFreshTimeDoctorToken;
use App\Services\TimeDoctor\Exceptions\TimeDoctorCredentialsMissingException;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::fake(['td.test/api/1.0/login' => Http::response(['data' => ['token' => 'new-token', 'expiresAt' => now()->addDay()->toIso8601String()]])]);
});

test('a token that is not close to expiry is reused without logging in', function (): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();

    $token = $organization->run(fn() => resolve(EnsureFreshTimeDoctorToken::class)->handle($connection));

    expect($token)->toBe($connection->token);
    Http::assertNothingSent();
});

test('an expired or forced token logs in again and saves the new one', function (bool $forceLogin): void {
    [$organization, , $connection] = $this->connectedTimeDoctorOrganization();
    $organization->run(fn() => $connection->update(['token_expires_at' => $forceLogin ? now()->addDay() : now()->addMinute()]));

    $token = $organization->run(fn() => resolve(EnsureFreshTimeDoctorToken::class)->handle($connection, $forceLogin));

    expect($token)->toBe('new-token')
        ->and($organization->run(fn() => TimeDoctorConnection::query()->first()->token))->toBe('new-token');
})->with(['close to expiry' => false, 'forced' => true]);

test('missing credentials throw instead of calling Time Doctor', function (): void {
    $owner        = App\Models\User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $connection   = $organization->run(fn() => TimeDoctorConnection::factory()->withoutCredentials()->create());

    expect(fn() => $organization->run(fn() => resolve(EnsureFreshTimeDoctorToken::class)->handle($connection)))
        ->toThrow(TimeDoctorCredentialsMissingException::class);
    Http::assertNothingSent();
});
