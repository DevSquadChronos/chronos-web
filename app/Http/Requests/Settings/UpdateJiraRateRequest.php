<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;

class UpdateJiraRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('manageIntegrations', $organization);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'hours_per_point' => ['nullable', 'numeric', 'min:0.01', 'max:1000'],
        ];
    }

    public function hoursPerPoint(): ?float
    {
        $hoursPerPoint = $this->validated('hours_per_point');

        return $hoursPerPoint === null ? null : (float) $hoursPerPoint;
    }
}
