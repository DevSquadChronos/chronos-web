<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('suspicious_activity_occurrences', function (Blueprint $table) {
            $table->index(['user_id', 'pattern', 'occurred_at'], 'suspicious_activity_occurrences_user_pattern_occurred_index');
        });
    }

    public function down(): void
    {
        Schema::table('suspicious_activity_occurrences', function (Blueprint $table) {
            $table->index('user_id', 'suspicious_activity_occurrences_user_id_foreign');
            $table->dropIndex('suspicious_activity_occurrences_user_pattern_occurred_index');
        });
    }
};
