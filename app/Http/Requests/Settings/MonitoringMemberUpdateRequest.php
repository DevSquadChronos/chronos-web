<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Enums\IdleReminder;
use App\Enums\ScreenshotInterval;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MonitoringMemberUpdateRequest extends FormRequest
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
            'screenshot_capture'          => ['present', 'nullable', 'boolean'],
            'blur_screenshots'            => ['present', 'nullable', 'boolean'],
            'screenshot_interval_minutes' => ['present', 'nullable', Rule::enum(ScreenshotInterval::class)],
            'idle_reminder_minutes'       => ['present', 'nullable', Rule::enum(IdleReminder::class)],
            'usb_monitoring'              => ['present', 'nullable', 'boolean'],
            'git_remote_monitoring'       => ['present', 'nullable', 'boolean'],
        ];
    }
}
