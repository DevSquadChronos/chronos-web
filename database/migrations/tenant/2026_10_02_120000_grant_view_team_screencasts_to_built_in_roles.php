<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const string PERMISSION = 'view team screencasts';

    /** @var array<int, string> */
    private const array ROLE_SLUGS = ['owner', 'admin', 'manager'];

    public function up(): void
    {
        $now = now();

        $rows = DB::table('roles')
            ->whereIn('slug', self::ROLE_SLUGS)
            ->pluck('id')
            ->map(fn($roleId) => [
                'role_id'    => $roleId,
                'permission' => self::PERMISSION,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->all();

        DB::table('role_permissions')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        DB::table('role_permissions')
            ->where('permission', self::PERMISSION)
            ->whereIn('role_id', DB::table('roles')->whereIn('slug', self::ROLE_SLUGS)->select('id'))
            ->delete();
    }
};
