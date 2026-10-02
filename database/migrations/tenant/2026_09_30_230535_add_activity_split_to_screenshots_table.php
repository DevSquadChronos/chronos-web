<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('screenshots', function (Blueprint $table) {
            $table->unsignedTinyInteger('keyboard_activity_percent')->nullable()->after('activity_percent');
            $table->unsignedTinyInteger('mouse_activity_percent')->nullable()->after('keyboard_activity_percent');
        });
    }

    public function down(): void
    {
        Schema::table('screenshots', function (Blueprint $table) {
            $table->dropColumn(['keyboard_activity_percent', 'mouse_activity_percent']);
        });
    }
};
