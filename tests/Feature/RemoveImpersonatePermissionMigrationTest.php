<?php

declare(strict_types = 1);

use App\Enums\Can;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('the impersonate permission and its grants are removed while other permissions stay', function (): void {
    seedPermissions();

    $admin         = User::factory()->can(Can::AccessAdmin)->create();
    $impersonateId = DB::table('permissions')->insertGetId(['name' => 'can impersonate', 'created_at' => now(), 'updated_at' => now()]);

    DB::table('permission_user')->insert(['permission_id' => $impersonateId, 'user_id' => $admin->id]);

    (require database_path('migrations/2026_12_09_180249_remove_impersonate_permission.php'))->up();

    expect(DB::table('permissions')->where('name', 'can impersonate')->exists())->toBeFalse()
        ->and($admin->permissions()->pluck('name')->all())->toBe([Can::AccessAdmin->value]);
});
