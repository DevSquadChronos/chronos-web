<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        foreach (['view team dashboard', 'view user dashboard'] as $permission) {
            DB::table('role_permissions')->insertOrIgnoreUsing(
                ['role_id', 'permission', 'created_at', 'updated_at'],
                DB::table('roles')
                    ->whereIn('slug', ['owner', 'admin'])
                    ->selectRaw('id, ?, ?, ?', [$permission, now(), now()]),
            );
        }

        DB::table('role_permissions')->where('permission', 'view admin dashboard')->delete();
    }

    public function down(): void
    {
        DB::table('role_permissions')->insertOrIgnoreUsing(
            ['role_id', 'permission', 'created_at', 'updated_at'],
            DB::table('roles')
                ->whereIn('slug', ['owner', 'admin'])
                ->selectRaw("id, 'view admin dashboard', ?, ?", [now(), now()]),
        );

        DB::table('role_permissions')
            ->whereIn('permission', ['view team dashboard', 'view user dashboard'])
            ->whereIn('role_id', DB::table('roles')->whereIn('slug', ['owner', 'admin'])->select('id'))
            ->delete();
    }
};
