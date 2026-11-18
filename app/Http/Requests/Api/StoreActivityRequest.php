<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Enums\MeetingApp;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\TrackingSession;
use App\Models\TrackingSubmission;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        $trackingSession = TrackingSession::query()->forClientSession($this->clientSessionId())->first();

        if ($trackingSession instanceof TrackingSession) {
            return $this->user()->can('store', [Activity::class, $trackingSession, $this->organization()]);
        }

        TrackingSubmission::query()->pendingSessionFor($this->clientSessionId(), $this->user()->id)->firstOrFail();

        return $this->user()->isMemberOf($this->organization());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'mouse_activity_percent'    => ['required', 'integer', 'min:0', 'max:100'],
            'keyboard_activity_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'keystrokes'                => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'mouse_movements'           => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'meeting_app'               => ['nullable', Rule::enum(MeetingApp::class)],
            'captured_at'               => ['required', 'date_format:Y-m-d\TH:i:sP'],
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

    public function mouseActivityPercent(): int
    {
        return $this->integer('mouse_activity_percent');
    }

    public function keyboardActivityPercent(): int
    {
        return $this->integer('keyboard_activity_percent');
    }

    public function keystrokes(): ?int
    {
        return $this->filled('keystrokes') ? $this->integer('keystrokes') : null;
    }

    public function mouseMovements(): ?int
    {
        return $this->filled('mouse_movements') ? $this->integer('mouse_movements') : null;
    }

    public function meetingApp(): ?MeetingApp
    {
        return $this->enum('meeting_app', MeetingApp::class);
    }

    public function capturedAt(): CarbonImmutable
    {
        return $this->date('captured_at', 'Y-m-d\TH:i:sP')->toImmutable();
    }
}
