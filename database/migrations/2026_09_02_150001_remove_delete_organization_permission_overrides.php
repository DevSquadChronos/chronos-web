<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('organization_user_permission_overrides')->where('permission', 'delete organization')->delete();
    }

    public function down(): void
    {
        // Intentionally irreversible: the removed permission no longer exists
        // in the OrganizationPermission enum, so there is nothing valid to restore.
    }
};
