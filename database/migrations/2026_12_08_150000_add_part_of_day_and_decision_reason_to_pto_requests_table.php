<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pto_requests', function (Blueprint $table): void {
            $table->boolean('part_of_day')->default(false)->after('expected_seconds');
            $table->text('decision_reason')->nullable()->after('decided_at');
        });

        $this->backfillPartOfDay();
    }

    /**
     * Existing single-day requests shorter than the member's day were asked as part of a day. Only the
     * stored seconds are known, so the day is the member's current one: weekly hours that changed since
     * the request can misjudge it.
     */
    public function backfillPartOfDay(): void
    {
        DB::table('pto_requests')
            ->join('organizations', 'organizations.id', '=', 'pto_requests.organization_id')
            ->leftJoin('organization_user', fn(JoinClause $join) => $join
                ->on('organization_user.organization_id', '=', 'pto_requests.organization_id')
                ->on('organization_user.user_id', '=', 'pto_requests.user_id'))
            ->where(fn(Builder $query) => $query
                ->whereNull('pto_requests.batch_id')
                ->orWhereIn('pto_requests.batch_id', fn(Builder $single) => $single
                    ->fromSub(DB::table('pto_requests')->select('batch_id')->whereNotNull('batch_id')->groupBy('batch_id')->havingRaw('COUNT(*) = 1'), 'single_day_batches')
                    ->select('batch_id')))
            ->whereRaw('pto_requests.expected_seconds < ROUND(COALESCE(organization_user.expected_weekly_hours, organizations.expected_weekly_hours) / 5 * 3600)')
            ->update(['pto_requests.part_of_day' => true]);
    }

    public function down(): void
    {
        Schema::table('pto_requests', function (Blueprint $table): void {
            $table->dropColumn(['part_of_day', 'decision_reason']);
        });
    }
};
