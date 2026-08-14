<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('central models keep querying the central database while tenancy is initialized', function () {
    $organization = Organization::factory()->create();

    User::factory()->create();

    tenancy()->initialize($organization);

    $centralConnection = config('tenancy.database.central_connection');

    expect(DB::getDefaultConnection())->toBe('tenant')
        ->and((new User())->getConnectionName())->toBe($centralConnection)
        ->and((new Organization())->getConnectionName())->toBe($centralConnection)
        ->and((new Permission())->getConnectionName())->toBe($centralConnection)
        ->and(User::query()->count())->toBeGreaterThan(0);

    tenancy()->end();
});
