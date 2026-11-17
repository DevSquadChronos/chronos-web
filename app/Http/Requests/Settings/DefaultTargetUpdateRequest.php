<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Models\Organization;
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
            'default_target_minutes' => ['required', 'integer', 'between:60,720', 'multiple_of:30'],
        ];
    }
}
