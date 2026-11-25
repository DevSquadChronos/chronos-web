<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pto_requests', function (Blueprint $table): void {
            $table->uuid('batch_id')->nullable()->after('user_id')->index();
        });

        DB::table('pto_requests')->whereNull('batch_id')->pluck('id')->each(
            fn(int $id): int => DB::table('pto_requests')->where('id', $id)->update(['batch_id' => (string) Str::uuid()]),
        );
    }

    public function down(): void
    {
        Schema::table('pto_requests', function (Blueprint $table): void {
            $table->dropIndex(['batch_id']);
            $table->dropColumn('batch_id');
        });
    }
};
