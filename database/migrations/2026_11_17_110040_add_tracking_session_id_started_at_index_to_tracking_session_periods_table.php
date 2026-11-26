<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tracking_session_periods', function (Blueprint $table) {
            $table->index(['tracking_session_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::table('tracking_session_periods', function (Blueprint $table) {
            $table->index('tracking_session_id', 'tracking_session_periods_tracking_session_id_foreign');
            $table->dropIndex(['tracking_session_id', 'started_at']);
        });
    }
};
