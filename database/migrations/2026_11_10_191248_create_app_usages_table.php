<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('app_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tracking_session_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('identifier');
            $table->unsignedSmallInteger('seconds');
            $table->dateTime('captured_at');
            $table->timestamps();

            $table->unique(['tracking_session_id', 'kind', 'identifier', 'captured_at'], 'app_usages_session_usage_captured_unique');
            $table->index(['organization_id', 'captured_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_usages');
    }
};
