<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tracking_commands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 16);
            $table->string('status', 16);
            $table->string('outcome', 32)->nullable();
            $table->timestamp('expires_at', 3);
            $table->unsignedBigInteger('claimed_by_token_id')->nullable();
            $table->timestamp('claimed_at', 3)->nullable();
            $table->timestamp('completed_at', 3)->nullable();
            $table->timestamps(3);

            $table->index(['organization_id', 'user_id', 'status', 'expires_at'], 'tracking_commands_pending_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracking_commands');
    }
};
