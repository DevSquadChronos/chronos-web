<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Http\Requests\Concerns\ValidatesMonitoringSettings;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;

class MonitoringUpdateRequest extends FormRequest
{
    use ValidatesMonitoringSettings;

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
            ...$this->monitoringSettingsRules(['required']),
            'members_can_delete_screenshots' => ['required', 'boolean'],
        ];
    }
}
