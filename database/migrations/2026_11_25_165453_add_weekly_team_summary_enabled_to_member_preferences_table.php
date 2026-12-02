<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('member_preferences', function (Blueprint $table): void {
            $table->boolean('weekly_team_summary_enabled')->default(true)->after('track_reminder_first_reminder_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('member_preferences', function (Blueprint $table): void {
            $table->dropColumn('weekly_team_summary_enabled');
        });
    }
};
