<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Models\Organization;
use App\Models\OrganizationUser;
use Illuminate\Foundation\Http\FormRequest;

class DefaultTargetUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('view', $organization);
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'default_target_minutes' => ['required', 'integer', 'between:' . OrganizationUser::MIN_TARGET_MINUTES . ',' . OrganizationUser::MAX_TARGET_MINUTES, 'multiple_of:30'],
        ];
    }
}
