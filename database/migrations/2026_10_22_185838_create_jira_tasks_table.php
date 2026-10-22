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
            $table->timestamps();

            $table->unique(['organization_id', 'jira_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jira_tasks');
    }
};
