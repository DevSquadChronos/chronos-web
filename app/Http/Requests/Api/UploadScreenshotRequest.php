<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Models\Organization;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UploadScreenshotRequest extends FormRequest
{
    private const array ISO_8601_FORMATS = [
        'Y-m-d\TH:i:sP',
        'Y-m-d\TH:i:s.vP',
        'Y-m-d\TH:i:s\Z',
        'Y-m-d\TH:i:s.v\Z',
    ];

    private ?TrackingSession $trackingSession = null;

    private ?TrackingSessionPeriod $resolvedPeriod = null;

    public function authorize(): bool
    {
        abort_unless($this->user()->can('view', $this->organization()), 404);

        $session = $this->organization()->run(
            fn() => TrackingSession::query()->forClientSession($this->route('clientSessionId'))->first()
        );

        abort_unless($session instanceof TrackingSession && $session->user_id === $this->user()->id, 404);

        $this->trackingSession = $session;

        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'image'         => ['required', 'image', 'mimes:png,jpeg,jpg', 'max:10240'],
            'captured_at'   => ['required', 'date_format:' . implode(',', self::ISO_8601_FORMATS)],
            'display_index' => ['required', 'integer', 'min:0'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $period = $this->organization()->run(fn(): ?TrackingSessionPeriod => TrackingSessionPeriod::query()
                ->where('tracking_session_id', $this->trackingSession()->id)
                ->where('started_at', '<=', $this->capturedAt())
                ->where(fn($query) => $query->whereNull('ended_at')->orWhere('ended_at', '>=', $this->capturedAt()))
                ->first());

            if (!$period instanceof TrackingSessionPeriod) {
                $validator->errors()->add('captured_at', 'No tracking period covers this capture moment.');

                return;
            }

            $this->resolvedPeriod = $period;
        });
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

    public function period(): TrackingSessionPeriod
    {
        return $this->resolvedPeriod ?? throw new \RuntimeException('Tracking session period not resolved yet.');
    }

    public function capturedAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('captured_at')->value());
    }

    public function displayIndex(): int
    {
        return $this->integer('display_index');
    }
}
