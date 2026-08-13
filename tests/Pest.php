<?php

declare(strict_types = 1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->afterEach(function () {
        // A request to a tenant route leaves tenancy initialized (the identification
        // middleware never reverts it), so the *default* connection is still 'tenant'
        // when the test ends. RefreshDatabase resolves the default connection to roll
        // its transaction back, which would reconnect to a tenant SQLite file that the
        // cleanup below is about to delete. Reverting to the central context first
        // keeps teardown on the central connection.
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        // RefreshDatabase resets the central MySQL DB between tests, but physical
        // per-tenant SQLite databases created by the TenantCreated pipeline are a
        // real side effect on disk that it never touches. They're named after the
        // organization's slug (see Organization::getDatabaseName()), so there's no
        // fixed prefix to glob on - delete every plain file directly under
        // database/ instead, leaving the tracked subdirectories alone.
        foreach (glob(database_path('*')) as $path) {
            if (!is_dir($path) && basename($path) !== '.gitignore') {
                @unlink($path);
            }
        }
    })
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

function seedPermissions(): void
{
    foreach (App\Enums\Can::cases() as $permission) {
        App\Models\Permission::factory()->create(['name' => $permission->value]);
    }
}
