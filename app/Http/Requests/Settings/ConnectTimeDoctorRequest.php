<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;

class ConnectTimeDoctorRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('manageIntegrations', $organization);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'email'    => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'email.required'    => __('Enter the Time Doctor email.'),
            'email.email'       => __('Enter a valid email address.'),
            'password.required' => __('Enter the Time Doctor password.'),
        ];
    }
}
