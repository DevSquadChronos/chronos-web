<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('jira_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('jira_project_id')->constrained('jira_projects')->cascadeOnDelete();
            $table->string('jira_id');
            $table->string('key');
            $table->string('name');
            $table->double('estimate_points')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('sprint_jira_id')->nullable();
            $table->string('sprint_name')->nullable();
            $table->timestamp('sprint_started_at')->nullable();
            $table->string('epic_key')->nullable();
            $table->string('epic_name')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'jira_id']);
            $table->index(['organization_id', 'completed_at']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreign('jira_task_id')->references('id')->on('jira_tasks')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropForeign(['jira_task_id']);
        });

        Schema::dropIfExists('jira_tasks');
    }
};
