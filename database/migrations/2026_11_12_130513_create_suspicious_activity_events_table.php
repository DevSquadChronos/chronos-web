<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('suspicious_activity_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('pattern', 50);
            $table->dateTime('started_at');
            $table->dateTime('last_occurred_at');
            $table->unsignedInteger('occurrences')->default(1);
            $table->dateTime('critical_notified_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'started_at']);
            $table->index(['organization_id', 'user_id', 'pattern', 'started_at'], 'suspicious_activity_events_dedup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suspicious_activity_events');
    }
};
