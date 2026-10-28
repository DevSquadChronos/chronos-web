<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::dropIfExists('project_jira_links');
        Schema::dropIfExists('jira_connections');

        Schema::create('jira_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('connected_by_user_id');
            $table->string('site');
            $table->string('cloud_id');
            $table->text('access_token');
            $table->text('refresh_token');
            $table->timestamp('token_expires_at');
            $table->string('sync_status')->default('idle');
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_sync_error')->nullable();
            $table->timestamps();

            $table->index('connected_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jira_connections');
    }
};
