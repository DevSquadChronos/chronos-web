<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('organization_user', function (Blueprint $table) {
            $table->unsignedSmallInteger('default_target_minutes')->nullable()->after('expected_weekly_hours');
        });
    }

    public function down(): void
    {
        Schema::table('organization_user', function (Blueprint $table) {
            $table->dropColumn('default_target_minutes');
        });
    }
};
