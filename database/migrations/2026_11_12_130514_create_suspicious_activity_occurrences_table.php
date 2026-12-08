<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('suspicious_activity_occurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('suspicious_activity_event_id')->constrained(indexName: 'suspicious_activity_occurrences_event_foreign')->cascadeOnDelete();
            $table->string('pattern', 50);
            $table->uuid('client_event_id');
            $table->dateTime('occurred_at');
            $table->text('details')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'user_id', 'pattern', 'client_event_id'], 'suspicious_activity_occurrences_client_event_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suspicious_activity_occurrences');
    }
};
