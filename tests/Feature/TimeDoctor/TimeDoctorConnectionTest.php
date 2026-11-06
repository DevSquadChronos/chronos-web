<?php

declare(strict_types = 1);

use App\Enums\TimeDoctorConnectionStatus;
use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

test('credentials are stored encrypted and never serialized', function () {
    $organization = Organization::factory()->create();

    $organization->run(function () {
        $connection = TimeDoctorConnection::factory()->create([
            'email'    => 'admin@example.com',
            'password' => 'plain-password',
            'token'    => 'plain-token',
        ]);

        $raw = DB::table('time_doctor_connections')->where('id', $connection->id)->first();

        expect($raw->email)->not->toBe('admin@example.com')
            ->and($raw->password)->not->toBe('plain-password')
            ->and($raw->token)->not->toBe('plain-token')
            ->and($connection->fresh()->password)->toBe('plain-password')
            ->and($connection->fresh()->email)->toBe('admin@example.com')
            ->and($connection->fresh()->token)->toBe('plain-token')
            ->and($connection->toArray())->not->toHaveKeys(['email', 'password', 'token']);
    });
});

test('clearing credentials nulls them and flips the status', function () {
    $organization = Organization::factory()->create();

    $organization->run(function () {
        $connection = TimeDoctorConnection::factory()->create();

        expect($connection->credentialsAreStored())->toBeTrue()
            ->and($connection->status)->toBe(TimeDoctorConnectionStatus::Connected);

        $connection->clearCredentials();

        $fresh = $connection->fresh();
        $raw   = DB::table('time_doctor_connections')->where('id', $connection->id)->first();

        expect($fresh->credentialsAreStored())->toBeFalse()
            ->and($fresh->status)->toBe(TimeDoctorConnectionStatus::CredentialsCleared)
            ->and($fresh->token_expires_at)->toBeNull()
            ->and($raw->email)->toBeNull()
            ->and($raw->password)->toBeNull()
            ->and($raw->token)->toBeNull()
            ->and($fresh->company_id)->toBe($connection->company_id);
    });
});

test('the without credentials state has none stored', function () {
    $organization = Organization::factory()->create();

    $organization->run(function () {
        expect(TimeDoctorConnection::factory()->withoutCredentials()->create()->credentialsAreStored())->toBeFalse();
    });
});

test('an organization has at most one connection', function () {
    $organization = Organization::factory()->create();

    $organization->run(function () {
        TimeDoctorConnection::factory()->create();

        expect(fn() => TimeDoctorConnection::factory()->create())->toThrow(UniqueConstraintViolationException::class);
    });
});

test('deleting a connection keeps its imports', function () {
    $organization = Organization::factory()->create();

    $organization->run(function () use ($organization) {
        $connection = TimeDoctorConnection::factory()->create();
        $import     = TimeDoctorImport::factory()->for($connection, 'connection')->create();

        expect($organization->timeDoctorConnection->is($connection))->toBeTrue()
            ->and($connection->imports->modelKeys())->toBe([$import->id]);

        $connection->delete();

        expect($import->fresh())->not->toBeNull()
            ->and($import->fresh()->time_doctor_connection_id)->toBeNull();
    });
});
