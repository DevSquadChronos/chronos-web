<?php

declare(strict_types = 1);

namespace App\Console\Commands;

use App\Actions\Alerts\EvaluateAlerts as EvaluateAlertsAction;
use App\Models\Organization;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('alerts:evaluate')]
#[Description('Evaluate active alerts against tracked time and broadcast notifications to recipients')]
class EvaluateAlerts extends Command
{
    public function handle(): int
    {
        $organizations = 0;
        $dispatched    = 0;

        Organization::query()->each(function (Organization $organization) use (&$organizations, &$dispatched): void {
            $organizations++;
            $dispatched += $organization->run(fn(): int => app(EvaluateAlertsAction::class)->handle());
        });

        Log::info('alerts:evaluate complete', [
            'organizations' => $organizations,
            'events'        => $dispatched,
        ]);

        $this->info("Evaluated alerts for {$organizations} organization(s); dispatched {$dispatched} notification(s).");

        return self::SUCCESS;
    }
}
