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
            $table->foreignId('project_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('jira_connection_id')->constrained()->cascadeOnDelete();
            $table->string('jira_project_id')->unique();
            $table->string('jira_project_key');
            $table->string('jira_project_name');
            $table->unsignedBigInteger('linked_by_user_id');
            $table->timestamps();

            $table->index('linked_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_jira_links');
    }
};
