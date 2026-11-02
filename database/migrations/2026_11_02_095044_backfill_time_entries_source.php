<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('time_entries')
            ->whereNotNull('manually_adjusted_at')
            ->where('source', 'tracked')
            ->chunkById(1000, function ($entries): void {
                DB::table('time_entries')
                    ->whereIn('id', $entries->pluck('id'))
                    ->update(['source' => 'manual']);
            });
    }

    public function down(): void
    {
        DB::table('time_entries')
            ->where('source', 'manual')
            ->update(['source' => 'tracked']);
    }
};
