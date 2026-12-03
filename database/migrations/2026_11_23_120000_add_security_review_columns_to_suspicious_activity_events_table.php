<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('suspicious_activity_events', function (Blueprint $table): void {
            $table->unsignedTinyInteger('severity')->default(2)->after('pattern');
            $table->string('command_rule', 50)->nullable()->after('severity');
            $table->string('subject')->nullable()->after('command_rule');
            $table->string('status', 20)->default('open')->after('occurrences');
            $table->foreignId('status_changed_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->dateTime('status_changed_at')->nullable()->after('status_changed_by');

            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('suspicious_activity_events', function (Blueprint $table): void {
            $table->dropForeign(['status_changed_by']);
            $table->dropIndex(['organization_id', 'status']);
            $table->dropColumn(['severity', 'command_rule', 'subject', 'status', 'status_changed_by', 'status_changed_at']);
        });
    }
};
