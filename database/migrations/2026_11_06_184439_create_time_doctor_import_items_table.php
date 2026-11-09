<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('time_doctor_import_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('time_doctor_import_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('time_doctor_import_window_id')->nullable();
            $table->string('entity');
            $table->string('outcome');
            $table->string('external_id')->nullable();
            $table->text('reason');
            $table->json('context')->nullable();
            $table->timestamps();

            $table->index('time_doctor_import_window_id', 'td_import_items_window_index');

            $table->index(['time_doctor_import_id', 'outcome', 'entity'], 'td_import_items_import_outcome_entity_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_doctor_import_items');
    }
};
