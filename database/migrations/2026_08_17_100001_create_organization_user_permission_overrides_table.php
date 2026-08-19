<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('organization_user_permission_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('permission');
            $table->boolean('granted');
            $table->timestamps();

            $table->unique(['organization_id', 'user_id', 'permission'], 'oupo_org_user_perm_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_user_permission_overrides');
    }
};
