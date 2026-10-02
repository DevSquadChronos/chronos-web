<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('time_entry_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('time_entry_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->string('action');
            $table->string('reason', 500);
            $table->json('changes')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'user_id']);
            $table->index(['time_entry_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entry_adjustments');
    }
};
