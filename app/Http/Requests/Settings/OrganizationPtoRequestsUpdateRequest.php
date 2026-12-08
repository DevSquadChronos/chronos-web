<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;

class OrganizationPtoRequestsUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('update', $organization);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'pto_requests_enabled'     => ['required', 'boolean'],
            'time_off_allowance_hours' => ['nullable', 'numeric', 'min:0', 'max:8784', 'decimal:0,2'],
        ];
    }
}
