<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('suspicious_activity_occurrences', function (Blueprint $table) {
            $table->string('computer_name')->nullable()->after('client_event_id');
        });
    }

    public function down(): void
    {
        Schema::table('suspicious_activity_occurrences', function (Blueprint $table) {
            $table->dropColumn('computer_name');
        });
    }
};
