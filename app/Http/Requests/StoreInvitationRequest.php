<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('inviteMember', $organization);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'emails'        => ['required', 'array', 'min:1'],
            'emails.*'      => ['required', 'email'],
            'access_type'   => ['required', Rule::in(['role', 'custom'])],
            'role'          => ['required_if:access_type,role', 'string'],
            'permissions'   => ['required_if:access_type,custom', 'array'],
            'permissions.*' => [Rule::enum(OrganizationPermission::class)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            /** @var Organization $organization */
            $organization = tenant();

            if ($this->input('access_type') === 'role') {
                $roleExists = $organization->run(
                    fn() => Role::query()->reusable()->where('slug', $this->input('role'))->exists()
                );

                if (!$roleExists) {
                    $validator->errors()->add('role', 'The selected role is invalid.');
                }
            }

            foreach ((array) $this->input('emails', []) as $index => $email) {
                if (!is_string($email)) {
                    continue;
                }

                if ($organization->users()->where('users.email', $email)->exists()) {
                    $validator->errors()->add("emails.{$index}", 'This person is already a member of the organization.');

                    continue;
                }

                $hasPendingInvitation = OrganizationInvitation::query()
                    ->where('organization_id', $organization->id)
                    ->where('email', $email)
                    ->whereNull('accepted_at')
                    ->where('expires_at', '>', now())
                    ->exists();

                if ($hasPendingInvitation) {
                    $validator->errors()->add("emails.{$index}", 'There is already a pending invitation for this address.');
                }
            }
        });
    }
}
