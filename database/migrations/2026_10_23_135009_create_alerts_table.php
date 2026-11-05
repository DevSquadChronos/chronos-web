<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('type', 20);
            $table->decimal('every_hours', 4, 1)->nullable();
            $table->json('thresholds')->nullable();
            $table->unsignedTinyInteger('idle_percent')->nullable();
            $table->decimal('idle_after_hours', 3, 1)->nullable();
            $table->json('project_ids');
            $table->string('audience', 20)->default('everyone');
            $table->json('role_ids');
            $table->json('member_ids');
            $table->json('recipients');
            $table->string('message', 200);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
