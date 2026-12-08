<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('requested_by_user_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('calendar_event_id', 1024)->charset('ascii')->collation('ascii_bin')->nullable();
            $table->string('jira_issue_id')->nullable();
            $table->string('jira_issue_key')->nullable();
            $table->boolean('is_from_jira')->default(false);
            $table->unsignedBigInteger('jira_task_id')->nullable()->unique();
            $table->boolean('is_ad_hoc')->default(false);
            $table->string('time_doctor_id')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('estimate_seconds')->nullable();
            $table->decimal('story_points', 6, 2)->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'jira_issue_id']);
            $table->unique(['organization_id', 'time_doctor_id']);
            $table->unique(['organization_id', 'user_id', 'calendar_event_id']);
            $table->index(['organization_id', 'requested_by_user_id']);
            $table->index(['organization_id', 'is_ad_hoc']);
            $table->index(['project_id', 'created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
