<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Foundation\Http\FormRequest;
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
            'emails'   => ['required', 'array', 'min:1'],
            'emails.*' => ['required', 'email'],
            'role'     => ['required', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var Organization $organization */
            $organization = tenant();

            $this->validateRole($validator, $organization);
            $this->validateEmails($validator, $organization);
        });
    }

    private function validateRole(Validator $validator, Organization $organization): void
    {
        $role = $this->input('role');

        if ($role === DefaultOrganizationRoles::OWNER) {
            $validator->errors()->add(
                'role',
                __('The Owner role cannot be assigned through an invitation.')
            );

            return;
        }

        $assignedRole = Role::query()
            ->with('rolePermissions')
            ->where('slug', $role)
            ->first();

        if (!$assignedRole instanceof Role) {
            $validator->errors()->add('role', __('The selected role is invalid.'));

            return;
        }

        if (!$this->user()->canAssignRole($organization, $assignedRole)) {
            $validator->errors()->add('role', __('You cannot invite someone to a role with permissions you do not have.'));
        }
    }

    private function validateEmails(
        Validator $validator,
        Organization $organization,
    ): void {
        foreach ((array) $this->input('emails', []) as $index => $email) {
            if (!is_string($email)) {
                continue;
            }

            if ($organization->users()->where('users.email', $email)->exists()) {
                $validator->errors()->add(
                    "emails.{$index}",
                    __('This person is already a member of the organization.')
                );

                continue;
            }

            $hasPendingInvitation = OrganizationInvitation::query()
                ->where('organization_id', $organization->id)
                ->where('email', $email)
                ->whereNull('accepted_at')
                ->where('expires_at', '>', now())
                ->exists();

            if ($hasPendingInvitation) {
                $validator->errors()->add(
                    "emails.{$index}",
                    __('There is already a pending invitation for this address.')
                );
            }
        }
    }
}
