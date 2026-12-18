<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->index(['organization_id', 'jira_issue_key']);
        });

        Schema::table('jira_tasks', function (Blueprint $table): void {
            $table->index(['organization_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropIndex(['organization_id', 'jira_issue_key']);
        });

        Schema::table('jira_tasks', function (Blueprint $table): void {
            $table->dropIndex(['organization_id', 'key']);
        });
    }
};
