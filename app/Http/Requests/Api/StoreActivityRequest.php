<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Enums\MeetingApp;
use App\Http\Requests\Concerns\AuthorizesTrackingSession;
use App\Http\Requests\Concerns\ResolvesRouteOrganization;
use App\Models\Activity;
use App\Models\TrackingSession;
use App\Support\DateFormat;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreActivityRequest extends FormRequest
{
    use AuthorizesTrackingSession;
    use ResolvesRouteOrganization;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'mouse_activity_percent'    => ['required', 'integer', 'min:0', 'max:100'],
            'keyboard_activity_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'keystrokes'                => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'mouse_movements'           => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'meeting_app'               => ['nullable', Rule::enum(MeetingApp::class)],
            'captured_at'               => ['required', 'date_format:' . DateFormat::ISO_8601_OFFSET],
        ];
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
        return $this->date('captured_at', DateFormat::ISO_8601_OFFSET)->toImmutable();
    }

    protected function canUseTrackingSession(TrackingSession $trackingSession): bool
    {
        return $this->user()->can('store', [Activity::class, $trackingSession, $this->organization()]);
    }
}
