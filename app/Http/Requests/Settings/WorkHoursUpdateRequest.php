<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;

class WorkHoursUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('viewCompanyInsights', $organization);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'expected_weekly_hours' => ['required', 'numeric', 'min:0', 'max:80', 'multiple_of:0.5'],
        ];
    }

    public function expectedWeeklyHours(): float
    {
        return (float) $this->validated('expected_weekly_hours');
    }
}
