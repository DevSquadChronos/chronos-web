<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Http\Requests\Concerns\AuthorizesTrackingSession;
use App\Http\Requests\Concerns\ResolvesRouteOrganization;
use App\Models\Screenshot;
use App\Models\TrackingSession;
use App\Models\TrackingSubmission;
use App\Support\DateFormat;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UploadScreenshotRequest extends FormRequest
{
    use AuthorizesTrackingSession {
        authorize as authorizeTrackingSession;
    }
    use ResolvesRouteOrganization;

    public function authorize(): bool
    {
        return $this->authorizeTrackingSession()
            && $this->user()->can('upload', [Screenshot::class, $this->organization()]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'image'         => ['required', 'image', 'mimes:png,jpeg,jpg', 'max:10240'],
            'captured_at'   => ['required', 'date_format:' . DateFormat::ISO_8601_OFFSET],
            'display_index' => ['required', 'integer', 'min:0'],
            'client_id'     => ['required', 'uuid', Rule::unique(Screenshot::class)->whereNot('user_id', $this->user()->id)],
        ];
    }

    public function capturedAt(): CarbonImmutable
    {
        return $this->date('captured_at', DateFormat::ISO_8601_OFFSET)->toImmutable();
    }

    public function displayIndex(): int
    {
        return $this->integer('display_index');
    }

    public function clientId(): string
    {
        return $this->validated('client_id');
    }

    protected function canUseTrackingSession(TrackingSession $trackingSession): bool
    {
        return $this->user()->can('uploadScreenshot', [$trackingSession, $this->organization()]);
    }

    /** Denies (403) instead of answering 404 when the user has no pending submission for the session. */
    protected function hasPendingSession(): bool
    {
        return TrackingSubmission::query()->pendingSessionFor($this->clientSessionId(), $this->user()->id)->exists();
    }
}
