<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('time_doctor_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('connected_by_user_id');
            $table->string('company_id');
            $table->string('company_name');
            $table->string('company_timezone')->nullable();
            $table->text('email')->nullable();
            $table->text('password')->nullable();
            $table->text('token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->string('status')->default('connected');
            $table->uuid('import_batch_id')->nullable();
            $table->unsignedBigInteger('import_started_by_user_id')->nullable();
            $table->date('import_start_date')->nullable();
            $table->json('import_summary')->nullable();
            $table->timestamps();

            $table->index('connected_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_doctor_connections');
    }
};
