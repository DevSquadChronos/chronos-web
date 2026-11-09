<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('time_doctor_import_windows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('time_doctor_import_id')->constrained()->cascadeOnDelete();
            $table->string('time_doctor_user_id');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status')->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->unsignedInteger('created')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->timestamps();

            $table->unique(['time_doctor_import_id', 'time_doctor_user_id', 'starts_on'], 'td_import_windows_import_user_start_unique');
            $table->index(['time_doctor_import_id', 'status'], 'td_import_windows_import_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_doctor_import_windows');
    }
};
