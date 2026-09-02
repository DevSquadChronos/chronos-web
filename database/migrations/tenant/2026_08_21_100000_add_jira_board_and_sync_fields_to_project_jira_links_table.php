<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('project_jira_links', function (Blueprint $table) {
            $table->string('jira_board_id')->nullable();
            $table->string('jira_board_name')->nullable();
            $table->string('sync_status')->default('idle');
            $table->timestamp('last_synced_at')->nullable();
            $table->json('last_sync_summary')->nullable();
            $table->string('last_sync_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('project_jira_links', function (Blueprint $table) {
            $table->dropColumn([
                'jira_board_id',
                'jira_board_name',
                'sync_status',
                'last_synced_at',
                'last_sync_summary',
                'last_sync_error',
            ]);
        });
    }
};
