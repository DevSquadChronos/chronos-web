<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('jira_tasks', function (Blueprint $table) {
            $table->string('issue_type')->nullable()->after('name');
            $table->boolean('is_epic')->default(false)->after('issue_type');
            $table->string('sprint_state')->nullable()->after('sprint_started_at');
            $table->timestamp('sprint_ended_at')->nullable()->after('sprint_state');
        });

        $this->backfillEpics();
    }

    /**
     * An issue is an epic when another issue of the same organization names it as its epic.
     */
    public function backfillEpics(): void
    {
        DB::statement('
            UPDATE jira_tasks
            INNER JOIN (
                SELECT DISTINCT organization_id, epic_key FROM jira_tasks WHERE epic_key IS NOT NULL
            ) AS epics
                ON epics.organization_id = jira_tasks.organization_id
                AND epics.epic_key = jira_tasks.`key`
            SET jira_tasks.is_epic = 1
        ');
    }

    public function down(): void
    {
        Schema::table('jira_tasks', function (Blueprint $table) {
            $table->dropColumn(['issue_type', 'is_epic', 'sprint_state', 'sprint_ended_at']);
        });
    }
};
