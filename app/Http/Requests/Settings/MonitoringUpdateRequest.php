<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Enums\IdleReminder;
use App\Enums\ScreenshotInterval;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MonitoringUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('updateMonitoring', $organization);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'screenshot_capture'             => ['required', 'boolean'],
            'blur_screenshots'               => ['required', 'boolean'],
            'screenshot_interval_minutes'    => ['required', Rule::enum(ScreenshotInterval::class)],
            'idle_reminder_minutes'          => ['required', Rule::enum(IdleReminder::class)],
            'usb_monitoring'                 => ['required', 'boolean'],
            'git_remote_monitoring'          => ['required', 'boolean'],
            'members_can_delete_screenshots' => ['required', 'boolean'],
        ];
    }
}
