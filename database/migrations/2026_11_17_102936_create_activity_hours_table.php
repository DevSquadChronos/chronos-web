<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('activity_hours', function (Blueprint $table) {
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('slot_start');
            $table->unsignedBigInteger('project_id')->default(0);
            $table->boolean('covered');
            $table->unsignedBigInteger('covering_project_id')->default(0);
            $table->boolean('in_timer_period');
            $table->unsignedInteger('samples');
            $table->unsignedInteger('activity_sum');
            $table->unsignedInteger('idle_units');
            $table->unsignedInteger('zero_samples');
            $table->unsignedInteger('meeting_samples');

            $table->primary(['organization_id', 'user_id', 'slot_start', 'project_id', 'covered', 'covering_project_id', 'in_timer_period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_hours');
    }
};
