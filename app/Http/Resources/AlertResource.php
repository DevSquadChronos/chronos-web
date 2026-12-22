<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Enums\AlertRecipient;
use App\Enums\AlertType;
use App\Models\Alert;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Alert
 */
class AlertResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'name'           => $this->name,
            'type'           => $this->type->value,
            'typeLabel'      => $this->type->label(),
            'triggerSummary' => $this->triggerSummary(),
            'notifiesLabel'  => $this->notifiesLabel(),
            'active'         => $this->active,
        ];
    }

    private function triggerSummary(): string
    {
        return match ($this->type) {
            AlertType::Hourly   => __('Every :duration added to a task', ['duration' => $this->hours($this->every_hours)]),
            AlertType::Estimate => __('At :thresholds% of the estimate', ['thresholds' => $this->thresholdsLabel()]),
            AlertType::Idle     => __('Idle above :percent% · after :duration tracked', [
                'percent'  => $this->idle_percent,
                'duration' => $this->hours($this->idle_after_hours),
            ]),
        };
    }

    private function thresholdsLabel(): string
    {
        $thresholds = collect($this->thresholds ?? [])->map(fn(mixed $threshold) => (int) $threshold)->sort()->values();

        return $thresholds->isEmpty() ? '–' : $thresholds->implode(' · ');
    }

    private function hours(?string $hours): string
    {
        return rtrim(rtrim($hours ?? '0', '0'), '.') . 'h';
    }

    private function notifiesLabel(): string
    {
        $labels = collect(AlertRecipient::cases())
            ->filter(fn(AlertRecipient $recipient) => $this->recipients->contains($recipient))
            ->map(fn(AlertRecipient $recipient) => $recipient->shortLabel());

        return $labels->isEmpty() ? __('No one') : $labels->implode(' · ');
    }
}
