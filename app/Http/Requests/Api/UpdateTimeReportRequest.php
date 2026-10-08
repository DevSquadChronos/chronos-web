<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Models\Organization;
use App\Models\TrackingSession;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTimeReportRequest extends FormRequest
{
    private ?TrackingSession $trackingSession = null;

    public function authorize(): bool
    {
        $this->trackingSession = $this->organization()->run(
            fn(): TrackingSession => TrackingSession::query()->forClientSession($this->route('clientSessionId'))->firstOrFail()
        );

        return $this->user()->can('reportTime', [$this->trackingSession, $this->organization()]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'elapsed_ms'  => ['required', 'integer', 'min:1', 'max:90000'],
            'captured_at' => ['required', 'date_format:Y-m-d\TH:i:sP'],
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

    public function elapsedMilliseconds(): int
    {
        return $this->integer('elapsed_ms');
    }
}
