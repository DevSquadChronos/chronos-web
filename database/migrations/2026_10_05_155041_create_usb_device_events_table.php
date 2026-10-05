<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('usb_device_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_event_id');
            $table->string('action', 20);
            $table->string('device_identifier');
            $table->string('volume_name')->nullable();
            $table->string('volume_uuid')->nullable();
            $table->string('vendor')->nullable();
            $table->string('model')->nullable();
            $table->unsignedSmallInteger('vendor_id')->nullable();
            $table->unsignedSmallInteger('product_id')->nullable();
            $table->unsignedBigInteger('capacity_bytes')->nullable();
            $table->string('filesystem', 50)->nullable();
            $table->unsignedSmallInteger('file_snapshot_total')->nullable();
            $table->boolean('file_snapshot_truncated')->default(false);
            $table->dateTime('occurred_at');
            $table->timestamps();

            $table->unique(['organization_id', 'user_id', 'client_event_id']);
            $table->index(['organization_id', 'user_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usb_device_events');
    }
};
