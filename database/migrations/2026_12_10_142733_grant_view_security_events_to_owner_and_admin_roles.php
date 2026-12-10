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
                ->selectRaw("id, 'view security events', ?, ?", [now(), now()]),
        );
    }

    /**
     * Nothing to undo: organizations created after the permission existed already gave it to these roles, and
     * other roles may have been granted it by hand, so deleting the rows would take it from them too.
     */
    public function down(): void {}
};
