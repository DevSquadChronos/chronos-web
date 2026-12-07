<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileDeleteRequest extends FormRequest
{
    use PasswordValidationRules;

    public function authorize(): bool
    {
        return !$this->session()->has('impersonate');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user  = $this->user();
        $rules = $user->password !== null ? ['password' => $this->currentPasswordRules()] : [];

        foreach ($user->ownedOrganizationsRequiringTransfer()->cursor() as $organization) {
            $rules["new_owners.{$organization->id}"] = [
                'required',
                'integer',
                Rule::notIn([$user->id]),
                $organization->exists('organization_user', 'user_id')->whereNull('deactivated_at'),
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'new_owners.*.required' => __('Choose a new owner for this organization.'),
            'new_owners.*.not_in'   => __('Choose an active member to become the new owner.'),
            'new_owners.*.exists'   => __('Choose an active member to become the new owner.'),
        ];
    }
}
