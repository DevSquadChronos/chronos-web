<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('jira_projects', function (Blueprint $table) {
            $table->timestamp('last_synced_at')->nullable()->after('hours_per_point');
        });
    }

    public function down(): void
    {
        Schema::table('jira_projects', function (Blueprint $table) {
            $table->dropColumn('last_synced_at');
        });
    }
};
