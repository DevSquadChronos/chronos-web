<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_calendar')->default(false);
            $table->text('description')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->string('time_doctor_id')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'is_calendar', 'name']);
            $table->unique(['organization_id', 'time_doctor_id']);
            $table->index(['organization_id', 'archived_at', 'name']);
            $table->index(['organization_id', 'archived_at', 'created_at', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
