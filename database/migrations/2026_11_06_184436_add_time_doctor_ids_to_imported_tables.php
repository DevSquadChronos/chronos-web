<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['organization_user', 'projects', 'tasks'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->string('time_doctor_id')->nullable();
                $table->unique(['organization_id', 'time_doctor_id']);
            });
        }

        Schema::table('time_entries', function (Blueprint $table) {
            $table->string('time_doctor_key', 64)->nullable();
            $table->unique(['organization_id', 'time_doctor_key']);
        });
    }

    public function down(): void
    {
        foreach (['organization_user', 'projects', 'tasks'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->dropUnique($tableName . '_organization_id_time_doctor_id_unique');
                $table->dropColumn('time_doctor_id');
            });
        }

        Schema::table('time_entries', function (Blueprint $table) {
            $table->dropUnique('time_entries_organization_id_time_doctor_key_unique');
            $table->dropColumn('time_doctor_key');
        });
    }
};
