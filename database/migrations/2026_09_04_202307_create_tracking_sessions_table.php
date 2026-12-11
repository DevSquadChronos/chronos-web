<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tracking_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_session_id')->unique();
            $table->unsignedBigInteger('user_id');
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->timestamp('started_at', 3);
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->unsignedBigInteger('unsynced_elapsed_ms')->default(0);
            $table->string('status');
            $table->timestamps(3);

            $table->index(['organization_id', 'user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracking_sessions');
    }
};
