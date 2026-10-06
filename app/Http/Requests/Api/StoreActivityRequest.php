<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Models\Activity;
use App\Models\Organization;
use App\Models\TrackingSession;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class StoreActivityRequest extends FormRequest
{
    private ?TrackingSession $trackingSession = null;

    public function authorize(): bool
    {
        $this->trackingSession = $this->organization()->run(
            fn(): TrackingSession => TrackingSession::query()->forClientSession($this->route('clientSessionId'))->firstOrFail()
        );

        return $this->user()->can('store', [Activity::class, $this->trackingSession, $this->organization()]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'mouse_activity_percent'    => ['required', 'integer', 'min:0', 'max:100'],
            'keyboard_activity_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'captured_at'               => ['required', 'date_format:Y-m-d\TH:i:sP'],
        ];
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    public function trackingSession(): TrackingSession
    {
        return $this->trackingSession ?? throw new \RuntimeException('Tracking session not resolved yet.');
    }

    public function mouseActivityPercent(): int
    {
        return $this->integer('mouse_activity_percent');
    }

    public function keyboardActivityPercent(): int
    {
        return $this->integer('keyboard_activity_percent');
    }

    public function capturedAt(): CarbonImmutable
    {
        return $this->date('captured_at', 'Y-m-d\TH:i:sP')->toImmutable();
    }
}
