<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('role_permissions')->insertOrIgnoreUsing(
            ['role_id', 'permission', 'created_at', 'updated_at'],
            DB::table('roles')
                ->whereIn('slug', ['owner', 'admin'])
                ->selectRaw("id, 'deactivate members', ?, ?", [now(), now()]),
        );
    }

    public function down(): void
    {
        DB::table('role_permissions')->where('permission', 'deactivate members')->delete();
    }
};
