<?php

declare(strict_types = 1);

namespace App\Console\Commands;

use App\Actions\Alerts\EvaluateAlerts as EvaluateAlertsAction;
use App\Models\Organization;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('alerts:evaluate')]
#[Description('Evaluate active alerts against tracked time and broadcast notifications to recipients')]
class EvaluateAlerts extends Command
{
    public function handle(EvaluateAlertsAction $evaluateAlerts): int
    {
        $this->pauseTelescope();

        $organizations = 0;
        $dispatched    = 0;
        $failed        = 0;

        Organization::query()->each(function (Organization $organization) use ($evaluateAlerts, &$organizations, &$dispatched, &$failed): void {
            $organizations++;

            try {
                $dispatched += $organization->run(fn(): int => $evaluateAlerts->handle());
            } catch (Throwable $exception) {
                $failed++;

                Log::error('alerts:evaluate failed for organization', [
                    'organization_id' => $organization->id,
                    'exception'       => $exception,
                ]);
            }
        });

        Log::info('alerts:evaluate complete', [
            'organizations' => $organizations,
            'events'        => $dispatched,
            'failed'        => $failed,
        ]);

        $this->info("Evaluated alerts for {$organizations} organization(s); dispatched {$dispatched} notification(s); {$failed} failed.");

        return self::SUCCESS;
    }

    private function pauseTelescope(): void
    {
        if (class_exists(\Laravel\Telescope\Telescope::class)) {
            \Laravel\Telescope\Telescope::stopRecording();
        }
    }
}
