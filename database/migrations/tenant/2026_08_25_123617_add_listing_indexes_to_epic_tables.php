<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->index(['archived_at', 'name']);
            $table->index(['archived_at', 'created_at', 'name']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->index(['project_id', 'created_at', 'id']);
        });

        Schema::table('task_templates', function (Blueprint $table) {
            $table->index(['name']);
            $table->index(['created_at', 'name']);
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex(['archived_at', 'name']);
            $table->dropIndex(['archived_at', 'created_at', 'name']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['project_id', 'created_at', 'id']);
        });

        Schema::table('task_templates', function (Blueprint $table) {
            $table->dropIndex(['name']);
            $table->dropIndex(['created_at', 'name']);
        });
    }
};
