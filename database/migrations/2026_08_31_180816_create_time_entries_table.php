<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source')->default('tracked');
            $table->unsignedBigInteger('user_id');
            $table->dateTime('started_at', 3);
            $table->dateTime('ended_at', 3)->nullable();
            $table->unsignedInteger('captured_seconds');
            $table->unsignedInteger('tracked_seconds');
            $table->dateTime('manually_adjusted_at', 3)->nullable();
            $table->string('time_doctor_key', 64)->nullable();
            $table->timestamps(3);
            $table->softDeletes();
            $table->unique(['organization_id', 'time_doctor_key']);

            $table->index(['organization_id', 'user_id', 'started_at']);
            $table->index(['organization_id', 'started_at']);
            $table->index(['organization_id', 'updated_at']);
            $table->index(['project_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entries');
    }
};
