<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('identifier');
            $table->string('computer_name')->nullable();
            $table->string('app_version', 50)->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'user_id', 'identifier']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
