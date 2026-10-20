<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tracking_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->uuid('client_session_id');
            $table->string('type');
            $table->string('status')->default('pending');
            $table->json('payload');
            $table->text('failure')->nullable();
            $table->timestamp('received_at', 3);
            $table->timestamp('processed_at', 3)->nullable();
            $table->timestamps(3);

            $table->index(['organization_id', 'client_session_id', 'status', 'id'], 'tracking_submissions_drain_index');
            $table->index(['status', 'processed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracking_submissions');
    }
};
