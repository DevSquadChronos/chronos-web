<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use App\Models\Organization;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransferOrganizationOwnershipRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * An impersonation session looks exactly like the owner's, and a passwordless
     * owner has no password step to stop it, so it may never transfer ownership.
     */
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return !$this->session()->has('impersonate')
            && $this->user()->can('transferOwnership', $organization);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        return array_filter([
            'user_id' => [
                'required',
                'integer',
                Rule::notIn([$this->user()->id]),
                $organization->exists('organization_user', 'user_id')->whereNull('deactivated_at'),
            ],
            'password' => $this->user()?->password !== null
                ? $this->currentPasswordRules()
                : null,
        ]);
    }
}
