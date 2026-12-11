<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('jira_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('jira_connection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('jira_id');
            $table->string('key');
            $table->string('name');
            $table->boolean('is_new')->default(false);
            $table->decimal('hours_per_point', 8, 2)->nullable();
            $table->timestamps();

            $table->unique(['jira_connection_id', 'jira_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jira_projects');
    }
};
