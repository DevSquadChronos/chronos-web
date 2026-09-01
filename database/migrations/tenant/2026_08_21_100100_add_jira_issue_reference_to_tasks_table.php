<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->string('jira_issue_id')->nullable();
            $table->string('jira_issue_key')->nullable();
            $table->unique(['project_id', 'jira_issue_id']);
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropUnique(['project_id', 'jira_issue_id']);
            $table->dropColumn(['jira_issue_id', 'jira_issue_key']);
        });
    }
};
