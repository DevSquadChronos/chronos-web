<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Models\Organization;
use App\Models\TrackingSession;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class UploadActivityRequest extends FormRequest
{
    private ?TrackingSession $trackingSession = null;

    public function authorize(): bool
    {
        $this->trackingSession = $this->organization()->run(
            fn(): ?TrackingSession => TrackingSession::query()->forClientSession($this->route('clientSessionId'))->first()
        );

        if (!$this->trackingSession instanceof TrackingSession) {
            abort(404);
        }

        return $this->user()->can('uploadActivity', [$this->trackingSession, $this->organization()]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'activity_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'captured_at'      => ['required', 'date_format:Y-m-d\TH:i:sP'],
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

    public function activityPercent(): int
    {
        return $this->integer('activity_percent');
    }

    public function capturedAt(): CarbonImmutable
    {
        return $this->date('captured_at', 'Y-m-d\TH:i:sP')->toImmutable();
    }
}
