<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $permissionIds = DB::table('permissions')->where('name', 'can impersonate')->pluck('id');

        DB::table('permission_user')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }

    public function down(): void
    {
        DB::table('permissions')->insert(['name' => 'can impersonate', 'created_at' => now(), 'updated_at' => now()]);
    }
};
