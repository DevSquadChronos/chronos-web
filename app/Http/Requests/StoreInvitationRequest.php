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
        /** @var array<int|string, mixed> $emails */
        $emails = (array) $this->input('emails', []);

        $candidates = collect($emails)->filter(fn(mixed $email): bool => is_string($email))->values()->all();

        if ($candidates === []) {
            return;
        }

        $memberEmails = $this->lowercased(
            $organization->users()->whereIn('users.email', $candidates)->pluck('users.email')->all()
        );

        $pendingEmails = $this->lowercased(
            OrganizationInvitation::query()
                ->where('organization_id', $organization->id)
                ->whereIn('email', $candidates)
                ->pending()
                ->pluck('email')
                ->all()
        );

        foreach ($emails as $index => $email) {
            if (!is_string($email)) {
                continue;
            }

            $normalizedEmail = str($email)->lower()->toString();

            if (isset($memberEmails[$normalizedEmail])) {
                $validator->errors()->add(
                    "emails.$index",
                    __('This person is already a member of the organization.')
                );

                continue;
            }

            if (isset($pendingEmails[$normalizedEmail])) {
                $validator->errors()->add(
                    "emails.$index",
                    __('There is already a pending invitation for this address.')
                );
            }
        }
    }

    /**
     * Key the emails by their lowercase form, matching the database's case-insensitive comparison.
     *
     * @param  array<int, string>  $emails
     * @return array<string, true>
     */
    private function lowercased(array $emails): array
    {
        return array_fill_keys(
            collect($emails)->map(fn(string $email): string => str($email)->lower()->toString())->all(),
            true,
        );
    }
}
