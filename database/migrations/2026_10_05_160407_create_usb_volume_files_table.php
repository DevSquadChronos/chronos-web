<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('usb_volume_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usb_device_event_id')->constrained()->cascadeOnDelete();
            $table->text('parent_path');
            $table->string('name');
            $table->boolean('is_directory');
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->char('path_hash', 64);

            $table->unique(['usb_device_event_id', 'path_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usb_volume_files');
    }
};
