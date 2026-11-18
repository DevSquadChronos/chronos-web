<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const string INDEX = 'activities_organization_id_captured_at_index';

    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->index(['organization_id', 'captured_at', 'tracking_session_id', 'mouse_activity_percent', 'keyboard_activity_percent', 'meeting_app'], self::INDEX);
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->index('organization_id', 'activities_organization_id_foreign');
            $table->dropIndex(self::INDEX);
        });
    }
};
