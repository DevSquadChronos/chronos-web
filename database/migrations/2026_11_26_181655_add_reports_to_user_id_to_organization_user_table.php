<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('organization_user', function (Blueprint $table) {
            $table->foreignId('reports_to_user_id')
                ->nullable()
                ->after('default_target_minutes')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('organization_user', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reports_to_user_id');
        });
    }
};
