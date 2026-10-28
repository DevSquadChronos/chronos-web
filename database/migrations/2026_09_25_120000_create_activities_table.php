<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tracking_session_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('mouse_activity_percent');
            $table->unsignedTinyInteger('keyboard_activity_percent');
            $table->unsignedInteger('keystrokes')->nullable();
            $table->unsignedInteger('mouse_movements')->nullable();
            $table->dateTime('captured_at');
            $table->timestamps();

            $table->unique(['tracking_session_id', 'captured_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};
