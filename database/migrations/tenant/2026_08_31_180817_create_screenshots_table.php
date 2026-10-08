<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('screenshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('time_entry_id')->constrained()->cascadeOnDelete();
            $table->dateTime('captured_at');
            $table->unsignedInteger('duration_seconds');
            $table->unsignedTinyInteger('activity_percent')->nullable();
            $table->unsignedTinyInteger('keyboard_activity_percent')->nullable();
            $table->unsignedTinyInteger('mouse_activity_percent')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index('captured_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('screenshots');
    }
};
