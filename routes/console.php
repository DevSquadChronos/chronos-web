<?php

declare(strict_types = 1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('tracking-submissions:prune')->daily();

Schedule::command('tracking-commands:prune')->daily();

Schedule::command('sanctum:prune-expired')->daily();

Schedule::command('passport:purge')->daily();

Schedule::command('mcp:prune-oauth-clients')->daily();

Schedule::command('estimates-exports:prune')->daily()->onOneServer();

Schedule::command('alerts:evaluate')->everyMinute()->withoutOverlapping()->onOneServer();

Schedule::command('team-summaries:send')->everyFifteenMinutes()->withoutOverlapping(30)->onOneServer();
Schedule::command('activity-summary:advance')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
