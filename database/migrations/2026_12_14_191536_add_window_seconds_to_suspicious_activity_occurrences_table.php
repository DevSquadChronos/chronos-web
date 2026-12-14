<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps the window of input an artificial-activity trigger covers in a plain column, so the dashboard sums it in SQL
 * instead of decrypting every trigger's details. The index gains the column so that sum reads the index alone.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('suspicious_activity_occurrences', function (Blueprint $table) {
            $table->unsignedSmallInteger('window_seconds')->nullable()->after('details');
            $table->index(['user_id', 'pattern', 'occurred_at', 'window_seconds'], 'suspicious_activity_occurrences_user_pattern_window_index');
            $table->dropIndex('suspicious_activity_occurrences_user_pattern_occurred_index');
        });

        DB::table('suspicious_activity_occurrences')
            ->where('pattern', 'artificial_activity')
            ->whereNotNull('details')
            ->select(['id', 'details'])
            ->lazyById()
            ->each(function (object $trigger): void {
                $windowSeconds = json_decode(Crypt::decryptString($trigger->details), true)['window_seconds'] ?? null;

                if (is_numeric($windowSeconds)) {
                    DB::table('suspicious_activity_occurrences')->where('id', $trigger->id)->update(['window_seconds' => (int) $windowSeconds]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('suspicious_activity_occurrences', function (Blueprint $table) {
            $table->index(['user_id', 'pattern', 'occurred_at'], 'suspicious_activity_occurrences_user_pattern_occurred_index');
            $table->dropIndex('suspicious_activity_occurrences_user_pattern_window_index');
            $table->dropColumn('window_seconds');
        });
    }
};
