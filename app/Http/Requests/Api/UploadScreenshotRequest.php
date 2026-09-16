<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Models\Organization;
use App\Models\TrackingSession;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class UploadScreenshotRequest extends FormRequest
{
    private ?TrackingSession $trackingSession = null;

    public function authorize(): bool
    {
        $this->trackingSession = $this->organization()->run(
            fn(): ?TrackingSession => TrackingSession::query()->forClientSession($this->route('clientSessionId'))->first()
        );

        return $this->trackingSession instanceof TrackingSession
            && $this->user()->can('uploadScreenshot', [$this->trackingSession, $this->organization()]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'image'            => ['required', 'image', 'mimes:png,jpeg,jpg', 'max:10240'],
            'captured_at'      => ['required', 'date_format:Y-m-d\TH:i:sP'],
            'display_index'    => ['required', 'integer', 'min:0'],
            'activity_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'client_id'        => ['nullable', 'uuid'],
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

    public function capturedAt(): CarbonImmutable
    {
        return $this->date('captured_at', 'Y-m-d\TH:i:sP')->toImmutable();
    }

    public function displayIndex(): int
    {
        return $this->integer('display_index');
    }

    public function activityPercent(): ?int
    {
        $activityPercent = $this->validated('activity_percent');

        return $activityPercent === null ? null : (int) $activityPercent;
    }

    public function clientId(): ?string
    {
        return $this->validated('client_id');
    }
}
