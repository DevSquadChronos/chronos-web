<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $now = now();

        DB::table('roles')
            ->whereIn('slug', ['owner', 'admin'])
            ->select('id')
            ->chunkById(500, function (Collection $roles) use ($now): void {
                DB::table('role_permissions')->insertOrIgnore($roles->map(fn(object $role): array => [
                    'role_id'    => $role->id,
                    'permission' => 'deactivate members',
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            });
    }

    public function down(): void
    {
        DB::table('role_permissions')->where('permission', 'deactivate members')->delete();
    }
};
