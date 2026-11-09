<?php

declare(strict_types = 1);

namespace App\Actions\Alerts;

use App\Http\Resources\AlertResource;
use App\Models\Alert;
use Illuminate\Support\Arr;

class SummarizeAlert
{
    public function __construct(private readonly ResolveAlertAudiences $resolveAlertAudiences) {}

    /**
     * Describes an alert, saved or not, with the same labels and reach the alerts list shows.
     *
     * @return array{triggerSummary: string, notifiesLabel: string, projectsLabel: string, peopleLabel: string, reach: int, reachLabel: string}
     */
    public function handle(Alert $alert): array
    {
        /** @var array{triggerSummary: string, notifiesLabel: string} $labels */
        $labels = Arr::only(new AlertResource($alert)->resolve(), ['triggerSummary', 'notifiesLabel']);

        /** @var array{projectsLabel: string, peopleLabel: string, reach: int, reachLabel: string} $audience */
        $audience = Arr::first($this->resolveAlertAudiences->handle(collect([$alert])));

        return [...$labels, ...$audience];
    }
}
