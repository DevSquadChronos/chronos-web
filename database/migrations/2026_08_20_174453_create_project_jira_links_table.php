<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('project_jira_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('jira_connection_id')->constrained()->cascadeOnDelete();
            $table->string('jira_project_id');
            $table->string('jira_project_key');
            $table->string('jira_project_name');
            $table->unsignedBigInteger('linked_by_user_id');
            $table->string('jira_board_id')->nullable();
            $table->string('jira_board_name')->nullable();
            $table->decimal('hours_per_point', 6, 2)->nullable();
            $table->string('sync_status')->default('idle');
            $table->timestamp('last_synced_at')->nullable();
            $table->json('last_sync_summary')->nullable();
            $table->string('last_sync_error')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'jira_project_id']);
            $table->index('linked_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_jira_links');
    }
};
