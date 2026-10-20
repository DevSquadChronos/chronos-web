<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Models\Organization;
use App\Models\TrackingSession;
use App\Models\TrackingSubmission;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class UploadScreenshotRequest extends FormRequest
{
    public function authorize(): bool
    {
        $trackingSession = TrackingSession::query()->forClientSession($this->clientSessionId())->first();

        if ($trackingSession instanceof TrackingSession) {
            return $this->user()->can('uploadScreenshot', [$trackingSession, $this->organization()]);
        }

        return $this->hasPendingSession() && $this->user()->isMemberOf($this->organization());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'image'         => ['required', 'image', 'mimes:png,jpeg,jpg', 'max:10240'],
            'captured_at'   => ['required', 'date_format:Y-m-d\TH:i:sP'],
            'display_index' => ['required', 'integer', 'min:0'],
            'client_id'     => ['required', 'uuid'],
        ];
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    public function clientSessionId(): string
    {
        /** @var string $clientSessionId */
        $clientSessionId = $this->route('clientSessionId');

        return $clientSessionId;
    }

    public function capturedAt(): CarbonImmutable
    {
        return $this->date('captured_at', 'Y-m-d\TH:i:sP')->toImmutable();
    }

    public function displayIndex(): int
    {
        return $this->integer('display_index');
    }

    public function clientId(): string
    {
        return $this->validated('client_id');
    }

    private function hasPendingSession(): bool
    {
        return TrackingSubmission::query()->pendingSessionFor($this->clientSessionId(), $this->user()->id)->exists();
    }
}
