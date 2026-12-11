<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('screenshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->uuid('client_id')->nullable()->unique();
            $table->foreignId('tracking_session_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('time_entry_id')->constrained()->cascadeOnDelete();
            $table->dateTime('captured_at');
            $table->unsignedInteger('duration_seconds');
            $table->unsignedTinyInteger('keyboard_activity_percent')->nullable();
            $table->unsignedTinyInteger('mouse_activity_percent')->nullable();
            $table->unsignedInteger('keystrokes')->nullable();
            $table->unsignedInteger('mouse_movements')->nullable();
            $table->string('disk')->nullable();
            $table->string('path')->nullable();
            $table->string('thumbnail_path')->nullable();
            $table->unsignedTinyInteger('display_index')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['organization_id', 'captured_at']);
            $table->index(['organization_id', 'user_id', 'captured_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('screenshots');
    }
};
