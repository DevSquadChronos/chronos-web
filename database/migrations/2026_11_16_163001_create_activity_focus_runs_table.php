<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('activity_focus_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('started_at');
            $table->unsignedInteger('seconds');

            $table->index(['organization_id', 'user_id', 'started_at', 'seconds'], 'activity_focus_runs_read_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_focus_runs');
    }
};
