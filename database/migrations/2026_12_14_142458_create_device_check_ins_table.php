<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('device_check_ins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->dateTime('seen_at');

            $table->unique(['device_id', 'seen_at']);
            $table->index(['organization_id', 'device_id', 'seen_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_check_ins');
    }
};
