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
            AlertType::Hourly   => 'Every ' . $this->hours($this->every_hours) . 'h added to a task',
            AlertType::Estimate => 'At ' . $this->thresholdsLabel() . '% of the estimate',
            AlertType::Idle     => 'Idle above ' . $this->idle_percent . '% · after ' . $this->hours($this->idle_after_hours) . 'h tracked',
        };
    }

    private function thresholdsLabel(): string
    {
        $thresholds = collect($this->thresholds ?? [])->map(fn(mixed $threshold) => (int) $threshold)->sort()->values();

        return $thresholds->isEmpty() ? '–' : $thresholds->implode(' · ');
    }

    private function hours(?string $hours): string
    {
        return rtrim(rtrim($hours ?? '0', '0'), '.');
    }

    private function notifiesLabel(): string
    {
        $labels = collect(AlertRecipient::cases())
            ->filter(fn(AlertRecipient $recipient) => $this->recipients->contains($recipient))
            ->map(fn(AlertRecipient $recipient) => $recipient->shortLabel());

        return $labels->isEmpty() ? 'No one' : $labels->implode(' · ');
    }
}
