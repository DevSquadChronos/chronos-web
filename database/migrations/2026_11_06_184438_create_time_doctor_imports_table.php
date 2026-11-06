<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('time_doctor_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('time_doctor_connection_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('started_by_user_id');
            $table->date('start_date')->nullable();
            $table->string('status')->default('pending');
            $table->string('current_phase')->nullable();
            $table->unsignedInteger('total_steps')->default(0);
            $table->unsignedInteger('completed_steps')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('last_error')->nullable();
            $table->json('summary')->nullable();
            $table->timestamps();

            $table->index('started_by_user_id');
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_doctor_imports');
    }
};
