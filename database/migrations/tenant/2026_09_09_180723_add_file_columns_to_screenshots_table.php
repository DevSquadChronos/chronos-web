<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('screenshots', function (Blueprint $table) {
            $table->foreignId('tracking_session_period_id')->after('id')->constrained()->cascadeOnDelete();
            $table->string('disk')->nullable()->after('activity_percent');
            $table->string('path')->nullable()->after('disk');
            $table->unsignedTinyInteger('display_index')->nullable()->after('path');
        });
    }

    public function down(): void
    {
        Schema::table('screenshots', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tracking_session_period_id');
            $table->dropColumn(['disk', 'path', 'display_index']);
        });
    }
};
