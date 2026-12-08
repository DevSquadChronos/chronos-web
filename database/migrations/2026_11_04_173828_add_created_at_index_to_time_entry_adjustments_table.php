<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('time_entry_adjustments', function (Blueprint $table) {
            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('time_entry_adjustments', function (Blueprint $table) {
            $table->dropIndex(['organization_id', 'created_at']);
        });
    }
};
