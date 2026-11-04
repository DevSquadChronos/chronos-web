<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('monitoring_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('scope_type');
            $table->unsignedBigInteger('scope_id');
            $table->boolean('screenshot_capture')->nullable();
            $table->boolean('blur_screenshots')->nullable();
            $table->unsignedSmallInteger('screenshot_interval_minutes')->nullable();
            $table->unsignedSmallInteger('idle_reminder_minutes')->nullable();
            $table->boolean('usb_monitoring')->nullable();
            $table->boolean('git_remote_monitoring')->nullable();
            $table->boolean('members_can_delete_screenshots')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'scope_type', 'scope_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitoring_settings');
    }
};
