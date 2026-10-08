<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Models\Organization;
use App\Models\TrackingSession;
use App\Models\TrackingSubmission;
use Illuminate\Foundation\Http\FormRequest;

class UpdateTimeReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $trackingSession = TrackingSession::query()->forClientSession($this->clientSessionId())->first();

        if ($trackingSession instanceof TrackingSession) {
            return $this->user()->can('reportTime', [$trackingSession, $this->organization()]);
        }

        abort_unless($this->hasPendingSession(), 404);

        return $this->user()->isMemberOf($this->organization());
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

    public function clientSessionId(): string
    {
        /** @var string $clientSessionId */
        $clientSessionId = $this->route('clientSessionId');

        return $clientSessionId;
    }

    public function elapsedMilliseconds(): int
    {
        return $this->integer('elapsed_ms');
    }

    private function hasPendingSession(): bool
    {
        return TrackingSubmission::query()->pendingSessionFor($this->clientSessionId(), $this->user()->id)->exists();
    }
}
