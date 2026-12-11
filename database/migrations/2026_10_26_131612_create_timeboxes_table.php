<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('timeboxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('limit_seconds');
            $table->string('counts', 16);
            $table->string('on_limit', 24);
            $table->boolean('warn_before_limit')->default(true);
            $table->date('warning_sent_on')->nullable();
            $table->date('limit_sent_on')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'user_id', 'task_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timeboxes');
    }
};
