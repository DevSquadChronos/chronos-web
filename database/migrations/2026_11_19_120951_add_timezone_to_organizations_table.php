<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('timezone')->default('UTC')->after('slug');
        });

        $this->backfill();
    }

    /**
     * Copies each organization owner's valid stored timezone onto the organization.
     * Organizations whose owner has no valid zone keep the UTC default. Idempotent.
     */
    public function backfill(): void
    {
        $validZones = timezone_identifiers_list();

        DB::table('organizations')
            ->join('organization_user', 'organization_user.organization_id', '=', 'organizations.id')
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->join('users', 'users.id', '=', 'organization_user.user_id')
            ->where('roles.slug', 'owner')
            ->whereNotNull('users.timezone')
            ->orderBy('organization_user.id')
            ->get(['organizations.id', 'users.timezone'])
            ->unique('id')
            ->filter(fn(object $row): bool => in_array($row->timezone, $validZones, true))
            ->each(fn(object $row) => DB::table('organizations')
                ->where('id', $row->id)
                ->update(['timezone' => $row->timezone]));
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('timezone');
        });
    }
};
